<script setup>
import { nextTick, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    url: {
        type: String,
        required: true,
    },
    zoom: {
        type: Number,
        default: 1,
    },
    rotation: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['loaded', 'error', 'page-change']);

const scrollContainerRef = ref(null);
const totalPages = ref(0);
const currentPage = ref(1);
const canvasMap = new Map();
const pageElements = new Map();

let pdfDoc = null;
let loadGeneration = 0;
let renderGeneration = 0;
let activeRenderTasks = [];
let intersectionObserver = null;
let abortController = null;

const setCanvasRef = (pageNum, el) => {
    if (el) {
        canvasMap.set(pageNum, el);
    } else {
        canvasMap.delete(pageNum);
    }
};

const setPageElRef = (pageNum, el) => {
    if (el) {
        pageElements.set(pageNum, el);
    } else {
        pageElements.delete(pageNum);
    }
};

const cancelRenderTasks = () => {
    for (const task of activeRenderTasks) {
        try {
            task.cancel();
        } catch {
            // Ignorar cancelación ya completada
        }
    }
    activeRenderTasks = [];
};

const cleanupObserver = () => {
    if (intersectionObserver) {
        intersectionObserver.disconnect();
        intersectionObserver = null;
    }
};

const cleanupDocument = async () => {
    cancelRenderTasks();
    cleanupObserver();
    if (abortController) {
        abortController.abort();
        abortController = null;
    }
    if (pdfDoc) {
        try {
            await pdfDoc.destroy();
        } catch {
            // Ignorar error de limpieza
        }
        pdfDoc = null;
    }
    totalPages.value = 0;
    currentPage.value = 1;
};

const setupPageObserver = () => {
    cleanupObserver();
    const root = scrollContainerRef.value;
    if (!root || typeof IntersectionObserver === 'undefined') {
        return;
    }

    intersectionObserver = new IntersectionObserver(
        (entries) => {
            let bestPage = null;
            let bestRatio = 0;
            for (const entry of entries) {
                if (entry.isIntersecting && entry.intersectionRatio > bestRatio) {
                    bestRatio = entry.intersectionRatio;
                    bestPage = Number(entry.target.dataset.pdfPage || 1);
                }
            }
            if (bestPage && bestPage !== currentPage.value) {
                currentPage.value = bestPage;
                emit('page-change', { page: bestPage, total: totalPages.value });
            }
        },
        {
            root,
            threshold: [0.25, 0.5, 0.75],
        }
    );

    pageElements.forEach((el) => intersectionObserver.observe(el));
};

const renderAllPages = async (onFirstPageRendered = null) => {
    if (!pdfDoc || totalPages.value === 0) {
        return;
    }

    const gen = ++renderGeneration;
    cancelRenderTasks();
    await nextTick();

    const containerWidth = Math.max(320, (scrollContainerRef.value?.clientWidth || 860) - 48);
    const maxDisplayWidth = Math.min(880, containerWidth);
    const dpr = Math.min(window.devicePixelRatio || 1, 2);

    for (let pageNum = 1; pageNum <= totalPages.value; pageNum++) {
        if (gen !== renderGeneration || !pdfDoc) {
            return;
        }

        const canvas = canvasMap.get(pageNum);
        if (!canvas) {
            continue;
        }

        try {
            const page = await pdfDoc.getPage(pageNum);
            if (gen !== renderGeneration) {
                return;
            }

            const baseViewport = page.getViewport({ scale: 1, rotation: props.rotation });
            const fitScale = maxDisplayWidth / baseViewport.width;
            const cssScale = Math.max(0.35, fitScale * props.zoom);
            const displayViewport = page.getViewport({ scale: cssScale, rotation: props.rotation });
            const renderViewport = page.getViewport({ scale: cssScale * dpr, rotation: props.rotation });

            canvas.width = Math.floor(renderViewport.width);
            canvas.height = Math.floor(renderViewport.height);
            canvas.style.width = `${Math.floor(displayViewport.width)}px`;
            canvas.style.height = `${Math.floor(displayViewport.height)}px`;

            const ctx = canvas.getContext('2d', { alpha: false });
            if (!ctx) {
                continue;
            }
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            const task = page.render({
                canvasContext: ctx,
                viewport: renderViewport,
            });
            activeRenderTasks.push(task);

            await task.promise;

            if (pageNum === 1 && typeof onFirstPageRendered === 'function') {
                onFirstPageRendered();
            }
        } catch (err) {
            if (err?.name === 'RenderingCancelledException') {
                return;
            }
        }
    }
};

const loadPdf = async (url) => {
    await cleanupDocument();
    if (!url) {
        return;
    }

    const myLoadGen = ++loadGeneration;
    abortController = new AbortController();

    try {
        const [pdfjsLib, workerModule, response] = await Promise.all([
            import('pdfjs-dist'),
            import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
            fetch(url, {
                credentials: 'same-origin',
                signal: abortController.signal,
            }),
        ]);

        if (myLoadGen !== loadGeneration) {
            return;
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        pdfjsLib.GlobalWorkerOptions.workerSrc = workerModule.default;

        const buffer = await response.arrayBuffer();
        if (myLoadGen !== loadGeneration) {
            return;
        }

        const loadingTask = pdfjsLib.getDocument({ data: buffer });
        const doc = await loadingTask.promise;
        if (myLoadGen !== loadGeneration) {
            await doc.destroy();
            return;
        }

        pdfDoc = doc;
        totalPages.value = doc.numPages;
        currentPage.value = 1;
        emit('page-change', { page: 1, total: doc.numPages });

        await nextTick();
        setupPageObserver();

        let signaledLoaded = false;
        const notifyLoaded = () => {
            if (!signaledLoaded && myLoadGen === loadGeneration) {
                signaledLoaded = true;
                emit('loaded', { total: doc.numPages });
            }
        };

        await renderAllPages(notifyLoaded);
        notifyLoaded();
    } catch (err) {
        if (err?.name === 'AbortError' || myLoadGen !== loadGeneration) {
            return;
        }
        emit('error', err);
    }
};

const goToPage = (pageNum) => {
    const target = Math.max(1, Math.min(totalPages.value, pageNum));
    const el = pageElements.get(target);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        currentPage.value = target;
        emit('page-change', { page: target, total: totalPages.value });
    }
};

const nextPage = () => goToPage(currentPage.value + 1);
const prevPage = () => goToPage(currentPage.value - 1);

watch(
    () => props.url,
    (nuevaUrl) => {
        loadPdf(nuevaUrl);
    },
    { immediate: true }
);

watch(
    () => [props.zoom, props.rotation],
    () => {
        if (pdfDoc) {
            renderAllPages();
        }
    }
);

onUnmounted(() => {
    loadGeneration += 1;
    renderGeneration += 1;
    cleanupDocument();
});

defineExpose({
    goToPage,
    nextPage,
    prevPage,
});
</script>

<template>
    <div
        ref="scrollContainerRef"
        class="w-full h-full overflow-y-auto overflow-x-auto custom-scroll px-4 sm:px-6 py-5 flex flex-col items-center gap-5"
    >
        <div
            v-for="pageNum in totalPages"
            :key="pageNum"
            :ref="(el) => setPageElRef(pageNum, el)"
            :data-pdf-page="pageNum"
            class="relative shrink-0 flex flex-col items-center"
        >
            <div class="rounded-xl overflow-hidden bg-white shadow-[0_24px_64px_-20px_rgba(0,0,0,0.85)] ring-1 ring-white/15">
                <canvas
                    :ref="(el) => setCanvasRef(pageNum, el)"
                    class="block"
                ></canvas>
            </div>
            <span
                v-if="totalPages > 1"
                class="mt-2 px-2.5 py-0.5 rounded-full bg-white/[0.06] border border-white/10 text-[10px] font-mono text-slate-300/80 tabular-nums"
            >
                Página {{ pageNum }} de {{ totalPages }}
            </span>
        </div>
    </div>
</template>
