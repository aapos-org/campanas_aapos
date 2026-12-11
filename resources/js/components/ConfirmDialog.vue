<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel?: string;
        destructive?: boolean;
        processing?: boolean;
        disabled?: boolean;
    }>(),
    {
        confirmLabel: 'Confirmar',
        destructive: false,
        processing: false,
        disabled: false,
    },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ confirm: [] }>();

// Follows the request the confirm handler starts: the button stays disabled while it runs
// (no double submit of an already deleted item) and the dialog closes when it succeeds.
// With validation errors it stays open so the page can show them.
const busy = ref(false);
let listeners: (() => void)[] = [];
const release = () => {
    listeners.forEach((off) => off());
    listeners = [];
};
onBeforeUnmount(release);

const confirm = () => {
    if (busy.value) {
        return;
    }

    release();
    let visitId: string | null = null;
    let failed = false;

    listeners = [
        router.on('before', (event) => {
            visitId ??= event.detail.visit.id;
            busy.value = true;
        }),
        router.on('error', (event) => {
            if (event.detail.visitId === visitId) {
                failed = true;
            }
        }),
        router.on('httpException', () => {
            failed = true;
        }),
        router.on('finish', (event) => {
            const visit = event.detail.visit;

            if (visit.id !== visitId) {
                return;
            }

            busy.value = false;
            release();

            if (visit.completed && !visit.cancelled && !failed) {
                open.value = false;
            }
        }),
    ];

    emit('confirm');

    // The handler did not start a request (local action): nothing to follow.
    if (visitId === null) {
        release();
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="description">
                    {{ description }}
                </DialogDescription>
            </DialogHeader>
            <slot />
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="open = false">
                    Cancelar
                </Button>
                <Button
                    :variant="destructive ? 'destructive' : 'default'"
                    :disabled="processing || busy || disabled"
                    @click="confirm"
                >
                    <Spinner v-if="processing || busy" />
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
