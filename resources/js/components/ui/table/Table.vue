<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
  containerClass?: HTMLAttributes["class"]
}>()
</script>

<template>
  <!-- The container carries the card surface, so the table does not blend into
       the page background, and keeps the table scrollable on narrow screens. -->
  <div
    data-slot="table-container"
    :class="
      cn(
        'bg-card relative w-full overflow-x-auto rounded-xl border',
        props.containerClass,
      )
    "
  >
    <table
      data-slot="table"
      :class="cn('w-full caption-bottom text-sm', props.class)"
    >
      <slot />
    </table>
  </div>
</template>
