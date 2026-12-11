<script setup lang="ts">
import { AlertCircle, CheckCircle2, Pencil } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * One section of the campaign summary (Para, De, Asunto…): a short summary that
 * opens in place to edit it, as in Mailchimp.
 */
defineProps<{
    id: string;
    title: string;
    complete: boolean;
    editing: boolean;
    canEdit: boolean;
    saving?: boolean;
    editLabel?: string;
}>();

const emit = defineEmits<{ edit: []; cancel: []; save: [] }>();
</script>

<template>
    <section
        class="glass-card p-4 sm:p-5"
        :aria-labelledby="`s-${id}`"
        :data-editing="editing || undefined"
    >
        <div class="flex items-start gap-3">
            <CheckCircle2
                v-if="complete"
                class="mt-0.5 size-5 shrink-0 text-emerald-600"
                aria-label="Completo"
            />
            <AlertCircle
                v-else
                class="mt-0.5 size-5 shrink-0 text-amber-600"
                aria-label="Pendiente"
            />
            <div class="min-w-0 flex-1 space-y-1">
                <h2 :id="`s-${id}`" class="font-semibold">{{ title }}</h2>
                <div
                    v-if="!editing"
                    class="space-y-0.5 text-sm text-muted-foreground"
                >
                    <slot name="summary" />
                </div>
            </div>
            <slot name="action">
                <Button
                    v-if="canEdit && !editing"
                    variant="outline"
                    size="sm"
                    class="shrink-0"
                    @click="emit('edit')"
                    ><Pencil aria-hidden="true" />{{
                        editLabel ?? 'Editar'
                    }}</Button
                >
            </slot>
        </div>
        <form
            v-if="editing"
            class="mt-4 space-y-4 sm:pl-8"
            @submit.prevent="emit('save')"
        >
            <slot name="form" />
            <div class="flex gap-2">
                <Button type="submit" :disabled="saving"
                    ><Spinner v-if="saving" />Guardar</Button
                >
                <Button
                    type="button"
                    variant="ghost"
                    :disabled="saving"
                    @click="emit('cancel')"
                    >Cancelar</Button
                >
            </div>
        </form>
    </section>
</template>
