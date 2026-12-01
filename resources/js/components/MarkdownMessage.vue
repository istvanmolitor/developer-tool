<script setup lang="ts">
import DOMPurify from "dompurify";
import { marked } from "marked";
import { computed } from "vue";

const props = defineProps<{
    /** Raw markdown text, typically an agent's terminal-style output. */
    content: string;
    /**
     * Colour context. `on-primary` remaps links, code and borders so the
     * content stays legible on a primary-coloured chat bubble.
     */
    variant?: "default" | "on-primary";
}>();

marked.setOptions({
    gfm: true,
    breaks: true,
});

/** Markdown → HTML, then sanitized so agent output can't inject scripts. */
const html = computed(() => {
    const rendered = marked.parse(props.content, { async: false }) as string;

    return DOMPurify.sanitize(rendered, {
        ADD_ATTR: ["target"],
    });
});
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div
        class="markdown-message"
        :class="{ 'on-primary': variant === 'on-primary' }"
        v-html="html"
    />
</template>

<style scoped>
.markdown-message {
    font-size: 0.875rem;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

/* Collapse the outer margins so bubbles stay tight. */
.markdown-message :deep(> :first-child) {
    margin-top: 0;
}

.markdown-message :deep(> :last-child) {
    margin-bottom: 0;
}

.markdown-message :deep(p),
.markdown-message :deep(ul),
.markdown-message :deep(ol),
.markdown-message :deep(blockquote),
.markdown-message :deep(pre),
.markdown-message :deep(table) {
    margin: 0.5rem 0;
}

.markdown-message :deep(h1),
.markdown-message :deep(h2),
.markdown-message :deep(h3),
.markdown-message :deep(h4) {
    margin: 0.75rem 0 0.375rem;
    font-weight: 600;
    line-height: 1.3;
}

.markdown-message :deep(h1) {
    font-size: 1.125rem;
}

.markdown-message :deep(h2) {
    font-size: 1.05rem;
}

.markdown-message :deep(h3) {
    font-size: 1rem;
}

.markdown-message :deep(h4) {
    font-size: 0.9375rem;
}

.markdown-message :deep(strong) {
    font-weight: 600;
}

.markdown-message :deep(a) {
    color: var(--primary);
    text-decoration: underline;
    text-underline-offset: 2px;
}

.markdown-message :deep(ul),
.markdown-message :deep(ol) {
    padding-left: 1.25rem;
}

.markdown-message :deep(ul) {
    list-style: disc;
}

.markdown-message :deep(ol) {
    list-style: decimal;
}

.markdown-message :deep(li) {
    margin: 0.125rem 0;
}

.markdown-message :deep(li > ul),
.markdown-message :deep(li > ol) {
    margin: 0.125rem 0;
}

.markdown-message :deep(blockquote) {
    border-left: 3px solid var(--border);
    padding-left: 0.75rem;
    color: var(--muted-foreground);
}

/* Inline code. */
.markdown-message :deep(code) {
    font-family: var(--font-mono);
    font-size: 0.8125em;
    background: color-mix(in oklab, var(--foreground) 8%, transparent);
    padding: 0.1em 0.35em;
    border-radius: var(--radius-sm);
    overflow-wrap: anywhere;
}

/* Fenced code blocks. */
.markdown-message :deep(pre) {
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 0.75rem;
    overflow-x: auto;
}

.markdown-message :deep(pre code) {
    background: transparent;
    padding: 0;
    border-radius: 0;
    font-size: 0.8125rem;
    overflow-wrap: normal;
    white-space: pre;
}

/* Tables. */
.markdown-message :deep(table) {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8125rem;
    display: block;
    overflow-x: auto;
}

.markdown-message :deep(th),
.markdown-message :deep(td) {
    border: 1px solid var(--border);
    padding: 0.375rem 0.625rem;
    text-align: left;
    vertical-align: top;
}

.markdown-message :deep(th) {
    background: color-mix(in oklab, var(--foreground) 6%, transparent);
    font-weight: 600;
}

.markdown-message :deep(hr) {
    border: none;
    border-top: 1px solid var(--border);
    margin: 0.75rem 0;
}

.markdown-message :deep(img) {
    max-width: 100%;
    height: auto;
    border-radius: var(--radius-sm);
}

/*
 * On a primary-coloured bubble the default palette would be illegible
 * (a primary link on a primary background, borders tinted from the page
 * foreground). Re-anchor everything to the bubble's own foreground.
 */
.markdown-message.on-primary :deep(a) {
    color: inherit;
}

.markdown-message.on-primary :deep(blockquote) {
    border-left-color: color-mix(
        in oklab,
        var(--primary-foreground) 40%,
        transparent
    );
    color: color-mix(in oklab, var(--primary-foreground) 85%, transparent);
}

.markdown-message.on-primary :deep(code) {
    background: color-mix(in oklab, var(--primary-foreground) 18%, transparent);
}

.markdown-message.on-primary :deep(pre) {
    background: color-mix(in oklab, var(--primary-foreground) 12%, transparent);
    border-color: color-mix(
        in oklab,
        var(--primary-foreground) 30%,
        transparent
    );
}

.markdown-message.on-primary :deep(th),
.markdown-message.on-primary :deep(td) {
    border-color: color-mix(
        in oklab,
        var(--primary-foreground) 30%,
        transparent
    );
}

.markdown-message.on-primary :deep(th) {
    background: color-mix(in oklab, var(--primary-foreground) 12%, transparent);
}

.markdown-message.on-primary :deep(hr) {
    border-top-color: color-mix(
        in oklab,
        var(--primary-foreground) 30%,
        transparent
    );
}
</style>
