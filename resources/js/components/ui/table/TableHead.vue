<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <th
    data-slot="table-head"
    :class="
      cn(
        'text-muted-foreground px-3 py-2 text-left align-middle font-medium',
        props.class,
      )
    "
  >
    <slot />
  </th>
</template>
