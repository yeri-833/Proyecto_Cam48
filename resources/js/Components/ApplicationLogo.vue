<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'completo',
    },
    forceTheme: {
        type: String,
        default: null,
    },
    size: {
        type: String,
        default: 'h-12',
    },
    alt: {
        type: String,
        default: 'CAM #48 Tonalpouhqui',
    },
});

const srcLight = computed(() => {
    if (props.variant === 'horizontal') {
        return '/logo-horizontal-claro.svg';
    }
    if (props.variant === 'isotipo') {
        return '/isotipo-cam.svg';
    }
    return '/logo-claro.svg';
});

const srcDark = computed(() => {
    if (props.variant === 'horizontal') {
        return '/logo-horizontal-oscuro.svg';
    }
    if (props.variant === 'isotipo') {
        return '/isotipo-cam.svg';
    }
    return '/logo-oscuro.svg';
});
</script>

<template>
    <img
        v-if="forceTheme === 'dark'"
        :src="srcDark"
        :alt="alt"
        :class="['w-auto object-contain select-none', size]"
    />
    <img
        v-else-if="forceTheme === 'light'"
        :src="srcLight"
        :alt="alt"
        :class="['w-auto object-contain select-none', size]"
    />
    <span v-else class="inline-flex items-center justify-center">
        <img
            :src="srcLight"
            :alt="alt"
            :class="['w-auto object-contain select-none dark:hidden', size]"
        />
        <img
            :src="srcDark"
            :alt="alt"
            :class="['w-auto object-contain select-none hidden dark:block', size]"
        />
    </span>
</template>
