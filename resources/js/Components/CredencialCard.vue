<script setup>
import { computed, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps({
    item: {
        type: Object,
        required: true,
    },
    qrSrc: {
        type: String,
        default: '',
    },
    ciclo: {
        type: String,
        default: 'Ciclo Escolar 2025-2026',
    },
    mode: {
        type: String,
        default: 'interactive', // 'interactive' | 'frente' | 'reverso'
    },
    isFlipped: {
        type: Boolean,
        default: false,
    },
    isMassPrint: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:isFlipped', 'flip']);

const internalFlipped = ref(props.isFlipped);

watch(
    () => props.isFlipped,
    (val) => {
        internalFlipped.value = val;
    }
);

const toggleFlip = () => {
    if (props.mode !== 'interactive') return;
    internalFlipped.value = !internalFlipped.value;
    emit('update:isFlipped', internalFlipped.value);
    emit('flip', internalFlipped.value);
};

const handleKeyDown = (e) => {
    if (props.mode !== 'interactive') return;
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
        e.preventDefault();
        toggleFlip();
    }
};

defineExpose({
    toggleFlip,
    isFlipped: internalFlipped,
});

const nombreVisible = computed(() => {
    if (props.item?.nombre_completo) {
        return props.item.nombre_completo;
    }
    return `${props.item?.nombre ?? ''} ${props.item?.apellido ?? ''}`.trim();
});

const etiquetaRolVisible = computed(() => {
    if (props.item?.etiqueta_rol) {
        return props.item.etiqueta_rol;
    }
    return props.item?.rol === 'Docente' ? 'Personal' : (props.item?.rol ?? '');
});

const etiquetaId = computed(() => (props.item?.rol === 'Alumno' ? 'MATRÍCULA' : 'IDENTIFICADOR'));

const vigencias = ['25-26', '26-27', '27-28', 'CAM48'];
</script>

<template>
    <!-- MODO 1: TARJETA INTERACTIVA 3D (Estilo institucional vertical tipo SIGU4) -->
    <div
        v-if="mode === 'interactive'"
        class="perspective-container select-none cursor-pointer group outline-2 outline-transparent focus-visible:ring-4 focus-visible:ring-sky-400 rounded-2xl"
        tabindex="0"
        role="button"
        :aria-pressed="internalFlipped"
        :aria-label="`Credencial de ${nombreVisible || 'titular'}. Cara visible: ${internalFlipped ? 'Reverso con QR' : 'Frente con foto'}. Presiona Enter o Espacio para girar.`"
        @click="toggleFlip"
        @keydown="handleKeyDown"
    >
        <div class="card-flipper" :class="{ 'is-flipped': internalFlipped }">
            <!-- ==================== FRENTE ==================== -->
            <div
                :aria-hidden="internalFlipped"
                class="card-face card-face-front glare-hover-sheen credencial-ivory text-[#2D2A26] shadow-2xl flex flex-col justify-between overflow-hidden relative border border-slate-300/80"
            >
                <!-- Cabecera sólida institucional (36%) con textura geométrica -->
                <div class="credencial-header-band h-[154px] px-4 pt-4 pb-3 shrink-0 relative overflow-hidden">
                    <div class="flex items-center justify-between gap-2.5 relative z-10">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <img src="/isotipo-cam.svg" alt="CAM #48" class="w-12 h-12 shrink-0 object-contain drop-shadow" />
                            <div class="h-9 w-px bg-white/35 shrink-0"></div>
                            <div class="min-w-0 text-left">
                                <p class="text-[7px] font-bold uppercase tracking-[0.14em] text-sky-200 leading-none">
                                    Educación Especial
                                </p>
                                <h4 class="text-[11px] font-black uppercase tracking-tight text-white leading-tight mt-0.5 font-display">
                                    CAM #48 Tonalpouhqui
                                </h4>
                                <p class="text-[8px] font-extrabold tracking-widest text-[#E5C578] leading-none mt-1">
                                    {{ ciclo }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Franja divisoria dorada -->
                <div class="h-[4px] w-full bg-[#C59B4B] shrink-0 relative z-10"></div>

                <!-- Fotografía vertical traslapada sobre la cabecera y el cuerpo -->
                <div class="absolute right-4 top-[82px] z-20 w-[94px] h-[118px] bg-white p-[3px] shadow-lg">
                    <div class="w-full h-full bg-slate-100 overflow-hidden flex items-center justify-center">
                        <img
                            v-if="item?.foto_url"
                            :src="item.foto_url"
                            class="w-full h-full object-cover"
                            :alt="`Foto de ${nombreVisible}`"
                        />
                        <div v-else class="text-slate-400 flex flex-col items-center justify-center w-full h-full bg-slate-50">
                            <AppIcon name="user" size="w-9 h-9 text-slate-300" />
                            <span class="text-[7px] font-bold uppercase tracking-widest mt-1">Sin foto</span>
                        </div>
                    </div>
                </div>

                <!-- Cuerpo marfil texturizado -->
                <div class="flex-1 px-4 pt-3 pb-2 flex flex-col justify-between relative overflow-hidden">
                    <!-- Marca de agua lateral izquierda -->
                    <img
                        src="/isotipo-cam.svg"
                        alt=""
                        aria-hidden="true"
                        class="absolute -left-8 top-6 w-36 h-36 opacity-[0.07] pointer-events-none select-none"
                    />

                    <!-- Etiqueta de rol a la izquierda -->
                    <div class="relative z-10 text-left pr-[108px]">
                        <span class="text-[12px] font-black uppercase tracking-[0.08em] text-[#102944] font-display">
                            {{ etiquetaRolVisible }}
                        </span>
                    </div>

                    <!-- Nombre y programa centrados -->
                    <div class="relative z-10 text-center px-1 mt-6">
                        <h3 class="text-[15px] font-black uppercase leading-snug text-[#102944] tracking-tight line-clamp-2 font-display">
                            {{ nombreVisible }}
                        </h3>
                        <p v-if="item?.subtitulo" class="text-[9.5px] font-extrabold uppercase text-[#2D2A26] mt-1.5 leading-snug line-clamp-2">
                            {{ item.subtitulo }}
                        </p>
                        <p class="text-[8px] font-semibold uppercase tracking-wider text-slate-600 mt-1">
                            Plantel <strong class="text-[#102944]">Nanchital, Veracruz</strong>
                        </p>
                    </div>

                    <!-- Matrícula / ID grande abajo a la izquierda -->
                    <div class="relative z-10 text-left pt-2 pb-1">
                        <span class="block text-[7.5px] font-bold uppercase tracking-widest text-slate-700">
                            {{ etiquetaId }}
                        </span>
                        <span class="block text-[21px] font-mono font-black text-[#1E1C1A] leading-none tracking-tight mt-0.5 tabular-nums">
                            {{ item?.id }}
                        </span>
                    </div>
                </div>

                <!-- Cenefa geométrica inferior de triángulos alternados -->
                <div class="h-[11px] w-full shrink-0 credencial-trim-triangles"></div>
            </div>

            <!-- ==================== REVERSO (CON QR) ==================== -->
            <div
                :aria-hidden="!internalFlipped"
                class="card-face card-face-back glare-hover-sheen credencial-ivory text-[#2D2A26] shadow-2xl flex flex-col justify-between overflow-hidden relative border border-slate-300/80"
            >
                <div class="flex-1 flex relative overflow-hidden">
                    <!-- Marca de agua lateral derecha -->
                    <img
                        src="/isotipo-cam.svg"
                        alt=""
                        aria-hidden="true"
                        class="absolute -right-8 bottom-8 w-36 h-36 opacity-[0.07] pointer-events-none select-none"
                    />

                    <!-- Columna izquierda de vigencias en dorado -->
                    <div class="w-[28px] shrink-0 py-4 pl-1.5 flex flex-col justify-center gap-2 relative z-10">
                        <div
                            v-for="v in vigencias"
                            :key="v"
                            class="bg-[#C59B4B] text-[#102944] rounded-sm py-2.5 flex items-center justify-center"
                        >
                            <span class="credencial-vertical-text text-[7.5px] font-black tracking-widest uppercase">
                                {{ v }}
                            </span>
                        </div>
                    </div>

                    <!-- Contenido principal reverso: QR arriba + tabla de datos -->
                    <div class="flex-1 px-4 pt-4 pb-3 flex flex-col items-center justify-between relative z-10 min-w-0">
                        <div class="p-2 bg-white border border-slate-300/90 rounded-lg shadow-xs">
                            <img
                                v-if="qrSrc"
                                :src="qrSrc"
                                class="w-[132px] h-[132px] object-contain block"
                                :alt="`Código QR Institucional de ${nombreVisible}`"
                            />
                            <div v-else class="w-[132px] h-[132px] bg-slate-50 animate-pulse rounded flex items-center justify-center text-slate-300">
                                <AppIcon name="qr" size="w-10 h-10" />
                            </div>
                        </div>

                        <!-- Tabla de 2 columnas con datos institucionales -->
                        <div class="w-full space-y-1.5 text-[8.5px] mt-2">
                            <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                                <span class="font-bold uppercase text-slate-700 shrink-0">Perfil:</span>
                                <span class="font-black uppercase text-[#102944] text-right truncate">{{ etiquetaRolVisible }}</span>
                            </div>
                            <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                                <span class="font-bold uppercase text-slate-700 shrink-0">{{ etiquetaId }}:</span>
                                <span class="font-mono font-black text-[#102944] text-right truncate">{{ item?.id }}</span>
                            </div>
                            <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                                <span class="font-bold uppercase text-slate-700 shrink-0">Detalle:</span>
                                <span class="font-bold text-[#2D2A26] text-right truncate">{{ item?.subtitulo || 'CAM #48' }}</span>
                            </div>
                            <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                                <span class="font-bold uppercase text-slate-700 shrink-0">Vigencia:</span>
                                <span class="font-bold text-[#2D2A26] text-right truncate">{{ ciclo.replace(/^Ciclo Escolar\s*/i, '') }}</span>
                            </div>
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="font-bold uppercase text-slate-700 shrink-0">Verificación:</span>
                                <span class="font-bold text-[#102944] text-right">Firma digital CAM #48</span>
                            </div>
                        </div>

                        <p class="text-[8px] font-medium text-center text-slate-700 leading-tight mt-1">
                            Presenta este código QR en el lector de puerta para registrar tu asistencia.
                        </p>
                    </div>
                </div>

                <!-- Pie sólido institucional -->
                <div class="bg-[#102944] text-white px-3.5 py-2.5 shrink-0 border-t-[3px] border-[#C59B4B] flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <img src="/isotipo-cam.svg" alt="CAM #48" class="w-5 h-5 shrink-0 object-contain" />
                        <span class="text-[7px] font-bold uppercase tracking-wider text-slate-200 truncate">
                            Uso personal e intransferible
                        </span>
                    </div>
                    <span class="text-[7px] font-black uppercase tracking-widest text-[#E5C578] shrink-0">
                        FAMILYLOCK
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- MODO 2: FRENTE PLANO ESTÁTICO (Impresión CR80) -->
    <div
        v-else-if="mode === 'frente'"
        class="credencial-card-shell credencial-ivory text-[#2D2A26] rounded-2xl flex flex-col justify-between overflow-hidden border border-slate-300 relative select-none"
        :class="{
            'print:float-left print:m-[3mm] print:shadow-none print:border-slate-300 print:break-inside-avoid': isMassPrint,
            'print:m-0 print:shadow-none': !isMassPrint,
        }"
    >
        <div class="credencial-header-band h-[154px] px-4 pt-4 pb-3 shrink-0 relative overflow-hidden">
            <div class="flex items-center gap-2.5 relative z-10">
                <img src="/isotipo-cam.svg" alt="CAM #48" class="w-12 h-12 shrink-0 object-contain" />
                <div class="h-9 w-px bg-white/35 shrink-0"></div>
                <div class="min-w-0 text-left">
                    <p class="text-[7px] font-bold uppercase tracking-[0.14em] text-sky-200 leading-none">
                        Educación Especial
                    </p>
                    <h4 class="text-[11px] font-black uppercase tracking-tight text-white leading-tight mt-0.5 font-display">
                        CAM #48 Tonalpouhqui
                    </h4>
                    <p class="text-[8px] font-extrabold tracking-widest text-[#E5C578] leading-none mt-1">
                        {{ ciclo }}
                    </p>
                </div>
            </div>
        </div>

        <div class="h-[4px] w-full bg-[#C59B4B] shrink-0 relative z-10"></div>

        <div class="absolute right-4 top-[82px] z-20 w-[94px] h-[118px] bg-white p-[3px] shadow-md">
            <div class="w-full h-full bg-slate-100 overflow-hidden flex items-center justify-center">
                <img v-if="item?.foto_url" :src="item.foto_url" class="w-full h-full object-cover" :alt="`Foto de ${nombreVisible}`" />
                <div v-else class="text-slate-400 flex flex-col items-center justify-center w-full h-full bg-slate-50">
                    <AppIcon name="user" size="w-9 h-9 text-slate-300" />
                    <span class="text-[7px] font-bold uppercase tracking-widest mt-1">Sin foto</span>
                </div>
            </div>
        </div>

        <div class="flex-1 px-4 pt-3 pb-2 flex flex-col justify-between relative overflow-hidden">
            <div class="relative z-10 text-left pr-[108px]">
                <span class="text-[12px] font-black uppercase tracking-[0.08em] text-[#102944] font-display">
                    {{ etiquetaRolVisible }}
                </span>
            </div>

            <div class="relative z-10 text-center px-1 mt-6">
                <h3 class="text-[15px] font-black uppercase leading-snug text-[#102944] tracking-tight line-clamp-2 font-display">
                    {{ nombreVisible }}
                </h3>
                <p v-if="item?.subtitulo" class="text-[9.5px] font-extrabold uppercase text-[#2D2A26] mt-1.5 leading-snug line-clamp-2">
                    {{ item.subtitulo }}
                </p>
                <p class="text-[8px] font-semibold uppercase tracking-wider text-slate-600 mt-1">
                    Plantel <strong class="text-[#102944]">Nanchital, Veracruz</strong>
                </p>
            </div>

            <div class="relative z-10 text-left pt-2 pb-1">
                <span class="block text-[7.5px] font-bold uppercase tracking-widest text-slate-500">
                    {{ etiquetaId }}
                </span>
                <span class="block text-[21px] font-mono font-black text-[#1E1C1A] leading-none tracking-tight mt-0.5 tabular-nums">
                    {{ item?.id }}
                </span>
            </div>
        </div>

        <div class="h-[11px] w-full shrink-0 credencial-trim-triangles"></div>
    </div>

    <!-- MODO 3: REVERSO PLANO ESTÁTICO (Impresión CR80) -->
    <div
        v-else-if="mode === 'reverso'"
        class="credencial-card-shell credencial-ivory text-[#2D2A26] rounded-2xl flex flex-col justify-between overflow-hidden border border-slate-300 relative select-none"
        :class="{
            'print:float-left print:m-[3mm] print:shadow-none print:border-slate-300 print:break-inside-avoid': isMassPrint,
            'print:m-0 print:shadow-none': !isMassPrint,
        }"
    >
        <div class="flex-1 flex relative overflow-hidden">
            <div class="w-[28px] shrink-0 py-4 pl-1.5 flex flex-col justify-center gap-2 relative z-10">
                <div
                    v-for="v in vigencias"
                    :key="v"
                    class="bg-[#C59B4B] text-[#102944] rounded-sm py-2.5 flex items-center justify-center"
                >
                    <span class="credencial-vertical-text text-[7.5px] font-black tracking-widest uppercase">
                        {{ v }}
                    </span>
                </div>
            </div>

            <div class="flex-1 px-4 pt-4 pb-3 flex flex-col items-center justify-between relative z-10 min-w-0">
                <div class="p-2 bg-white border border-slate-300/90 rounded-lg">
                    <img
                        v-if="qrSrc"
                        :src="qrSrc"
                        class="w-[132px] h-[132px] object-contain block"
                        :alt="`Código QR Institucional de ${nombreVisible}`"
                    />
                    <div v-else class="w-[132px] h-[132px] bg-slate-50 rounded flex items-center justify-center text-slate-300">
                        <AppIcon name="qr" size="w-10 h-10" />
                    </div>
                </div>

                <div class="w-full space-y-1.5 text-[8.5px] mt-2">
                    <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                        <span class="font-bold uppercase text-slate-500 shrink-0">Perfil:</span>
                        <span class="font-black uppercase text-[#102944] text-right truncate">{{ etiquetaRolVisible }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                        <span class="font-bold uppercase text-slate-500 shrink-0">{{ etiquetaId }}:</span>
                        <span class="font-mono font-black text-[#102944] text-right truncate">{{ item?.id }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                        <span class="font-bold uppercase text-slate-500 shrink-0">Detalle:</span>
                        <span class="font-bold text-[#2D2A26] text-right truncate">{{ item?.subtitulo || 'CAM #48' }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2 border-b border-[#C59B4B]/30 pb-1">
                        <span class="font-bold uppercase text-slate-500 shrink-0">Ciclo:</span>
                        <span class="font-bold text-[#2D2A26] text-right truncate">{{ ciclo }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="font-bold uppercase text-slate-500 shrink-0">Verificación:</span>
                        <span class="font-bold text-emerald-700 text-right">Firma digital CAM #48</span>
                    </div>
                </div>

                <p class="text-[7px] text-center text-slate-500 leading-tight mt-1">
                    Presenta este código QR en el lector de puerta FamilyLock para registrar tu asistencia.
                </p>
            </div>
        </div>

        <div class="bg-[#102944] text-white px-3.5 py-2.5 shrink-0 border-t-[3px] border-[#C59B4B] flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <img src="/isotipo-cam.svg" alt="CAM #48" class="w-5 h-5 shrink-0 object-contain" />
                <span class="text-[7px] font-bold uppercase tracking-wider text-slate-200 truncate">
                    Uso personal e intransferible
                </span>
            </div>
            <span class="text-[7px] font-black uppercase tracking-widest text-[#E5C578] shrink-0">
                FAMILYLOCK
            </span>
        </div>
    </div>
</template>

<style scoped>
.perspective-container {
    perspective: 1200px;
    width: 290px;
    height: 440px;
}

.card-flipper {
    position: relative;
    width: 290px;
    height: 440px;
    transform-style: preserve-3d;
    transition: transform 0.65s cubic-bezier(0.4, 0.2, 0.2, 1);
}

.card-flipper.is-flipped {
    transform: rotateY(180deg);
}

.card-face {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
    border-radius: 1rem;
    overflow: hidden;
}

.card-face-front {
    z-index: 2;
    transform: rotateY(0deg);
}

.card-face-back {
    z-index: 1;
    transform: rotateY(180deg);
}

.credencial-card-shell {
    width: 290px;
    height: 440px;
}

.credencial-header-band {
    background-color: #102944;
    background-image:
        linear-gradient(135deg, rgba(255, 255, 255, 0.04) 25%, transparent 25%),
        linear-gradient(225deg, rgba(255, 255, 255, 0.04) 25%, transparent 25%),
        linear-gradient(45deg, rgba(255, 255, 255, 0.04) 25%, transparent 25%),
        linear-gradient(315deg, rgba(255, 255, 255, 0.04) 25%, transparent 25%);
    background-size: 26px 26px;
}

.credencial-ivory {
    background-color: #f7f1e5;
    background-image:
        linear-gradient(135deg, rgba(197, 155, 75, 0.07) 25%, transparent 25%),
        linear-gradient(225deg, rgba(197, 155, 75, 0.07) 25%, transparent 25%),
        linear-gradient(45deg, rgba(197, 155, 75, 0.07) 25%, transparent 25%),
        linear-gradient(315deg, rgba(197, 155, 75, 0.07) 25%, transparent 25%);
    background-size: 28px 28px;
}

.credencial-trim-triangles {
    background-color: #f7f1e5;
    background-image:
        linear-gradient(135deg, #102944 50%, transparent 50%),
        linear-gradient(225deg, #c59b4b 50%, transparent 50%);
    background-size: 16px 11px;
    background-repeat: repeat-x;
}

.credencial-vertical-text {
    writing-mode: vertical-rl;
    transform: rotate(180deg);
    line-height: 1;
}

@media (prefers-reduced-motion: reduce) {
    .card-flipper {
        transition: none !important;
    }
    .card-flipper.is-flipped .card-face-front {
        opacity: 0 !important;
        pointer-events: none !important;
    }
    .card-flipper:not(.is-flipped) .card-face-back {
        opacity: 0 !important;
        pointer-events: none !important;
    }
    .card-flipper.is-flipped {
        transform: none !important;
    }
    .card-face-back {
        transform: none !important;
    }
}

@media print {
    .credencial-card-shell {
        width: 53.98mm !important;
        height: 85.60mm !important;
        max-width: 53.98mm !important;
        max-height: 85.60mm !important;
        box-shadow: none !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        border: 1px solid #94a3b8 !important;
        border-radius: 3.2mm !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>
