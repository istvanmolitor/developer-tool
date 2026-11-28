import { reactive, readonly } from 'vue';
import type { ButtonVariants } from '@/components/ui/button';

export type ConfirmOptions = {
    /** The question itself, e.g. "Törlöd a levelet?". */
    title: string;
    /** What happens when the user goes ahead; names the affected item. */
    description: string;
    /** Label of the button that carries out the action. */
    confirmLabel?: string;
    cancelLabel?: string;
    /** Destructive by default, since that is what a confirmation usually guards. */
    confirmVariant?: ButtonVariants['variant'];
};

type ConfirmState = {
    open: boolean;
    options: ConfirmOptions;
};

/**
 * One dialog serves the whole app, so the state lives in the module, not in a
 * component: {@see ConfirmDialog} renders it and every call site shares it.
 */
const state = reactive<ConfirmState>({
    open: false,
    options: { title: '', description: '' },
});

let settleCurrent: ((confirmed: boolean) => void) | null = null;

function settle(confirmed: boolean): void {
    const resolve = settleCurrent;

    settleCurrent = null;
    state.open = false;
    resolve?.(confirmed);
}

export function useConfirm() {
    /**
     * Ask the user to confirm an action. Resolves true when they go ahead and
     * false when they cancel (button, Esc, or a click outside the dialog).
     */
    function confirm(options: ConfirmOptions): Promise<boolean> {
        // A new question replaces an unanswered one, which counts as cancelled.
        settle(false);

        state.options = options;
        state.open = true;

        return new Promise<boolean>((resolve) => {
            settleCurrent = resolve;
        });
    }

    return { confirm };
}

/**
 * The shared state behind {@see useConfirm}, for the dialog component that
 * renders it. Call sites use `confirm()` instead.
 */
export function useConfirmDialog() {
    return { state: readonly(state), settle };
}
