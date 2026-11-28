<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  /** How many columns the message has to span. */
  colspan: number
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <tr data-slot="table-empty">
    <td
      :colspan="props.colspan"
      :class="
        cn('text-muted-foreground px-3 py-8 text-center', props.class)
      "
    >
      <slot />
    </td>
  </tr>
</template>
