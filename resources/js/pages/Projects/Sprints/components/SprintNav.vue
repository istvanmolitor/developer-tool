<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
import { Bot, DollarSign, ListTodo, TrendingUp } from "@lucide/vue";
import { computed } from "vue";
import projects from "@/routes/projects";

const props = defineProps<{
    project: string;
    sprint: number;
}>();

const page = usePage();

const items = computed(() => [
    {
        title: "Feladatok",
        icon: ListTodo,
        href: projects.sprints.show({
            project: props.project,
            sprint: props.sprint,
        }).url,
        component: "Projects/Sprints/Show",
    },
    {
        title: "Idővonal",
        icon: TrendingUp,
        href: projects.sprints.timeline({
            project: props.project,
            sprint: props.sprint,
        }).url,
        component: "Projects/Sprints/Timeline",
    },
    {
        title: "Gazdasági",
        icon: DollarSign,
        href: projects.sprints.economics({
            project: props.project,
            sprint: props.sprint,
        }).url,
        component: "Projects/Sprints/Economics",
    },
    {
        title: "Agentek",
        icon: Bot,
        href: projects.sprints.agents({
            project: props.project,
            sprint: props.sprint,
        }).url,
        component: "Projects/Sprints/Agents",
    },
]);

function isActive(component: string): boolean {
    return page.component === component;
}
</script>

<template>
    <nav class="flex items-center gap-1 overflow-x-auto border-b">
        <Link
            v-for="item in items"
            :key="item.component"
            :href="item.href"
            class="-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors"
            :class="
                isActive(item.component)
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
        >
            <component :is="item.icon" class="size-4" />
            {{ item.title }}
        </Link>
    </nav>
</template>
