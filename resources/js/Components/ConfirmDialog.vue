<script setup>
import { onUnmounted, watch } from 'vue';
import ActionButton from './ActionButton.vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '¿Confirmar acción?',
    },
    description: {
        type: String,
        default: '',
    },
    confirmText: {
        type: String,
        default: 'Confirmar',
    },
    cancelText: {
        type: String,
        default: 'Cancelar',
    },
    loadingText: {
        type: String,
        default: 'Procesando...',
    },
    loading: {
        type: Boolean,
        default: false,
    },
    variant: {
        type: String,
        default: 'danger', // danger | primary
    },
    icon: {
        type: String,
        default: 'power',
    },
    userName: {
        type: String,
        default: '',
    },
    userRole: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['confirm', 'cancel']);

const onKeydown = (event) => {
    if (event.key === 'Escape' && props.show && !props.loading) {
        emit('cancel');
    }
};

watch(
    () => props.show,
    (abierto) => {
        if (typeof window === 'undefined') return;
        if (abierto) {
            window.addEventListener('keydown', onKeydown);
        } else {
            window.removeEventListener('keydown', onKeydown);
        }
    },
    { immediate: true }
);

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeydown);
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition name="modal-pop">
            <div
                v-if="show"
                class="fixed inset-0 z-[65] flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
            >
                <div
                    class="fixed inset-0 bg-slate-950/55 backdrop-blur-xs"
                    aria-hidden="true"
                    @click="!loading && emit('cancel')"
                ></div>

                <div class="modal-panel relative w-full max-w-sm bg-white dark:bg-[#141A26] rounded-2xl shadow-2xl border border-slate-200/90 dark:border-white/10 p-6 z-10 space-y-5">
                    <div class="flex items-start gap-3.5">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 border"
                            :class="
                                variant === 'danger'
                                    ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-200/80 dark:border-rose-500/30'
                                    : 'bg-sky-50 dark:bg-sky-500/15 text-[#006894] dark:text-sky-300 border-sky-200/80 dark:border-sky-500/30'
                            "
                        >
                            <AppIcon :name="icon" size="w-5 h-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white leading-snug">
                                {{ title }}
                            </h3>
                            <p v-if="description" class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                {{ description }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="userName"
                        class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-slate-200/75 dark:border-white/[0.08]"
                    >
                        <div class="relative shrink-0">
                            <div class="w-9 h-9 rounded-full bg-[#006894] flex items-center justify-center font-display font-semibold text-xs text-white">
                                {{ userName.charAt(0).toUpperCase() }}
                            </div>
                            <span
                                class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-500 ring-2 ring-slate-50 dark:ring-[#141A26]"
                                aria-hidden="true"
                            ></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold text-slate-900 dark:text-white truncate">
                                {{ userName }}
                            </p>
                            <p v-if="userRole" class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                Sesión activa · {{ userRole }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-1">
                        <button
                            type="button"
                            class="btn-ghost text-xs"
                            :disabled="loading"
                            @click="emit('cancel')"
                        >
                            {{ cancelText }}
                        </button>
                        <ActionButton
                            :variant="variant"
                            size="sm"
                            :loading="loading"
                            :loading-text="loadingText"
                            @click="emit('confirm')"
                        >
                            {{ confirmText }}
                        </ActionButton>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
