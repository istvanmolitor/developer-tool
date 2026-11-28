<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirmDialog } from '@/composables/useConfirm';

const { state, settle } = useConfirmDialog();

// Esc and a click outside the dialog count as cancelling, like the browser's own dialog.
function onOpenChange(open: boolean): void {
    if (!open) {
        settle(false);
    }
}
</script>

<template>
    <Dialog :open="state.open" @update:open="onOpenChange">
        <!-- No close icon: the two buttons are the only way out, so the focus
             starts on "Mégse" and Enter cannot trigger the destructive action. -->
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader>
                <DialogTitle>{{ state.options.title }}</DialogTitle>
                <DialogDescription>
                    {{ state.options.description }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="settle(false)">
                    {{ state.options.cancelLabel ?? 'Mégse' }}
                </Button>
                <Button
                    :variant="state.options.confirmVariant ?? 'destructive'"
                    data-test="confirm-dialog-confirm"
                    @click="settle(true)"
                >
                    {{ state.options.confirmLabel ?? 'Törlés' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
