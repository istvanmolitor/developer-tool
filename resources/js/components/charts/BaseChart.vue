<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from "vue";
import { useAppearance } from "@/composables/useAppearance";

// ApexCharts is a large library used only on the sprint analytics pages. Load
// it on demand so it lands in its own async chunk, streamed in behind the
// skeleton rather than bundled into the page.
const VueApexCharts = defineAsyncComponent(() => import("vue3-apexcharts"));

type ApexOptions = Record<string, unknown>;

const props = withDefaults(
    defineProps<{
        type: string;
        series: unknown[];
        options?: ApexOptions;
        height?: number | string;
    }>(),
    { options: () => ({}), height: 320 },
);

const { resolvedAppearance } = useAppearance();

// ApexCharts touches `window`, so only render once mounted — keeps it safe
// under SSR and avoids a hydration mismatch.
const mounted = ref(false);
onMounted(() => {
    mounted.value = true;
});

// A brand-neutral categorical palette that reads in both themes.
const palette = [
    "#6366f1",
    "#22c55e",
    "#f59e0b",
    "#06b6d4",
    "#ec4899",
    "#8b5cf6",
    "#14b8a6",
    "#ef4444",
    "#eab308",
    "#3b82f6",
];

function isObject(value: unknown): value is Record<string, unknown> {
    return (
        typeof value === "object" && value !== null && !Array.isArray(value)
    );
}

// Deep-merge the caller's options onto the theme defaults so nested keys
// (chart, xaxis, …) combine instead of replacing each other.
function deepMerge(
    base: Record<string, unknown>,
    override: Record<string, unknown>,
): Record<string, unknown> {
    const result: Record<string, unknown> = { ...base };

    for (const [key, value] of Object.entries(override)) {
        const existing = result[key];
        result[key] =
            isObject(existing) && isObject(value)
                ? deepMerge(existing, value)
                : value;
    }

    return result;
}

const mergedOptions = computed<ApexOptions>(() => {
    const dark = resolvedAppearance.value === "dark";
    const muted = dark ? "#9ca3af" : "#6b7280";
    const gridBorder = dark ? "#2a2a2a" : "#e5e7eb";

    const defaults: Record<string, unknown> = {
        chart: {
            fontFamily: "inherit",
            toolbar: { show: false },
            background: "transparent",
            animations: { enabled: true, speed: 400 },
        },
        colors: palette,
        theme: { mode: dark ? "dark" : "light" },
        grid: { borderColor: gridBorder, strokeDashArray: 4 },
        dataLabels: { enabled: false },
        tooltip: { theme: dark ? "dark" : "light" },
        legend: { labels: { colors: muted } },
        stroke: { curve: "smooth", width: 2 },
        xaxis: {
            labels: { style: { colors: muted } },
            axisBorder: { color: gridBorder },
            axisTicks: { color: gridBorder },
        },
        yaxis: { labels: { style: { colors: muted } } },
    };

    return deepMerge(defaults, props.options);
});
</script>

<template>
    <div class="w-full">
        <VueApexCharts
            v-if="mounted"
            :type="type"
            :height="height"
            :options="mergedOptions"
            :series="series"
        />
        <div
            v-else
            class="animate-pulse rounded-lg bg-muted/50"
            :style="{
                height:
                    typeof height === 'number' ? `${height}px` : height,
            }"
        />
    </div>
</template>
