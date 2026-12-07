<script setup>
import { ref } from 'vue';
import { prefersReducedMotion } from '@/utils/motionEngine';

defineProps({
    as: {
        type: String,
        default: 'div',
    },
});

const cardRef = ref(null);
const spotStyle = ref({
    '--spot-x': '50%',
    '--spot-y': '50%',
    '--spot-opacity': '0',
});

const onPointerMove = (event) => {
    if (prefersReducedMotion() || !cardRef.value) return;
    const rect = cardRef.value.getBoundingClientRect();
    const x = event.clientX - rect.left;
    const y = event.clientY - rect.top;
    spotStyle.value = {
        '--spot-x': `${x.toFixed(1)}px`,
        '--spot-y': `${y.toFixed(1)}px`,
        '--spot-opacity': '1',
    };
};

const onPointerLeave = () => {
    spotStyle.value = {
        ...spotStyle.value,
        '--spot-opacity': '0',
    };
};
</script>

<template>
    <component
        :is="as"
        ref="cardRef"
        class="spotlight-card"
        :style="spotStyle"
        @pointermove="onPointerMove"
        @pointerleave="onPointerLeave"
    >
        <slot />
    </component>
</template>
