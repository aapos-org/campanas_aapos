<script setup lang="ts">
import { computed } from 'vue';
import { SCORE_PARTS, scoreLabel } from '@/lib/contentLint';
import type { ScorePart } from '@/types';

/**
 * Smart Brevity score (0–100) with its breakdown. Advisory: it never blocks anything.
 */
const props = withDefaults(
    defineProps<{
        score: number;
        breakdown?: ScorePart[];
        compact?: boolean;
    }>(),
    { breakdown: () => [], compact: false },
);

const level = computed(() => scoreLabel(props.score));
const toneClass = computed(
    () =>
        ({
            good: 'text-emerald-600 dark:text-emerald-400',
            ok: 'text-primary',
            low: 'text-amber-600 dark:text-amber-400',
        })[level.value.tone],
);
const ring = computed(() => `${Math.max(0, Math.min(100, props.score))}, 100`);
</script>

<template>
    <span
        v-if="compact"
        class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs tabular-nums"
        :title="`Smart Brevity: ${score}/100 · ${level.label}`"
        ><span class="font-semibold" :class="toneClass">{{ score }}</span
        ><span class="text-muted-foreground">/100</span></span
    >
    <div v-else class="space-y-2">
        <div class="flex items-center gap-3">
            <svg
                viewBox="0 0 36 36"
                class="size-14 shrink-0 -rotate-90"
                aria-hidden="true"
            >
                <circle
                    cx="18"
                    cy="18"
                    r="15.9155"
                    fill="none"
                    class="stroke-muted"
                    stroke-width="3.5"
                />
                <circle
                    cx="18"
                    cy="18"
                    r="15.9155"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="3.5"
                    stroke-linecap="round"
                    :stroke-dasharray="ring"
                    :class="toneClass"
                    class="transition-[stroke-dasharray] duration-500"
                />
            </svg>
            <p>
                <span
                    class="text-2xl font-semibold tabular-nums"
                    :class="toneClass"
                    >{{ score }}</span
                ><span class="text-sm text-muted-foreground">/100</span>
                <span class="block text-sm font-medium">{{ level.label }}</span>
            </p>
        </div>
        <details v-if="breakdown.length" class="text-xs">
            <summary class="cursor-pointer text-muted-foreground">
                Cómo se calcula
            </summary>
            <ul class="mt-2 space-y-1.5">
                <li
                    v-for="part in breakdown"
                    :key="part.key"
                    class="flex justify-between gap-2"
                >
                    <span
                        >{{ SCORE_PARTS[part.key]?.label ?? part.key }}
                        <span
                            v-if="part.points < part.max"
                            class="block text-muted-foreground"
                            >{{ SCORE_PARTS[part.key]?.tip }}</span
                        ></span
                    >
                    <span class="shrink-0 tabular-nums"
                        >{{ part.points }}/{{ part.max }}</span
                    >
                </li>
            </ul>
        </details>
    </div>
</template>
