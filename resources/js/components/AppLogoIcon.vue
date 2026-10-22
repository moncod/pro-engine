<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
        role="img"
        aria-label="TOR2Build"
    >
        <defs>
            <linearGradient
                id="tor2build-mark"
                x1="5"
                y1="4"
                x2="35"
                y2="37"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#10B981" />
                <stop offset="1" stop-color="#047857" />
            </linearGradient>
        </defs>
        <rect
            x="2"
            y="2"
            width="36"
            height="36"
            rx="11"
            fill="url(#tor2build-mark)"
        />
        <path
            d="M12.5 9.5h9.25l5.75 5.75V30.5h-15z"
            fill="none"
            stroke="white"
            stroke-width="2.2"
            stroke-linejoin="round"
        />
        <path
            d="M21.75 9.5v5.75h5.75"
            fill="none"
            stroke="white"
            stroke-width="2.2"
            stroke-linejoin="round"
        />
        <path
            d="m18.2 19-3 2.5 3 2.5m3.6-5 3 2.5-3 2.5"
            fill="none"
            stroke="white"
            stroke-width="2.1"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <circle cx="30.5" cy="29.5" r="3.5" fill="#FBBF24" />
        <path
            d="m29 29.5 1 1 2-2"
            fill="none"
            stroke="#064E3B"
            stroke-width="1.4"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
