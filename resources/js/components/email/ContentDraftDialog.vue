<script setup lang="ts">
import { ArrowLeft, Copy, Loader2, Sparkles } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { textOf } from '@/lib/contentLint';
import { requestJson } from '@/lib/http';
import { draftContent } from '@/routes/campaigns';
import { update as updateSubject } from '@/routes/campaigns/subject';
import type { DraftResponse } from '@/types';

/**
 * «Redactar con IA»: a Smart Brevity draft from notes, or a rewrite of the current email.
 * Nothing changes until the user inserts the draft or picks a subject.
 */
const props = defineProps<{
    campaignId: number;
    variant: string | null;
    maxWords: number;
    /** Current HTML of the editor, for «Reescribir». */
    getHtml: () => string | null;
}>();

const emit = defineEmits<{
    insert: [content: { html: string; mjml: string }];
    subject: [subject: string, preheader: string | null];
}>();

const open = defineModel<boolean>('open', { default: false });

const goals = [
    { value: 'informar', label: 'Informar una noticia o un avance' },
    { value: 'donativo', label: 'Pedir un donativo' },
    { value: 'invitar', label: 'Invitar a un evento o actividad' },
    { value: 'agradecer', label: 'Agradecer y mostrar resultados' },
    { value: 'otro', label: 'Otro' },
];

const mode = ref<'notes' | 'rewrite'>('notes');
const notes = ref('');
const goal = ref('informar');
const length = ref<'corto' | 'estandar'>('estandar');
const ctaUrl = ref('');
const working = ref(false);
const error = ref<string | null>(null);
const result = ref<DraftResponse | null>(null);
const applying = ref<string | null>(null);

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-input/30';

const draft = computed(() => result.value?.draft ?? null);
const previewHtml = computed(() => result.value?.html ?? '');
const shortWords = computed(() => Math.min(150, props.maxWords));
const words = computed(() =>
    result.value?.html
        ? (textOf(result.value.html).match(/[\p{L}\p{N}][\p{L}\p{N}'’-]*/gu)
              ?.length ?? 0)
        : 0,
);

const generate = async () => {
    const html = mode.value === 'rewrite' ? props.getHtml() : null;

    if (mode.value === 'rewrite' && html === null) {
        error.value = 'El editor todavía no está listo.';

        return;
    }

    working.value = true;
    error.value = null;

    try {
        const res = await requestJson<DraftResponse>(
            'POST',
            draftContent.url(props.campaignId),
            {
                mode: mode.value,
                notes: mode.value === 'notes' ? notes.value : null,
                html,
                goal: goal.value,
                length: length.value,
                cta_url: ctaUrl.value.trim() || null,
            },
        );

        if (res.available && res.draft) {
            result.value = res;
        } else {
            error.value = res.reason ?? 'No se pudo redactar el borrador.';
        }
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        working.value = false;
    }
};

const useSubject = async (subject: string) => {
    applying.value = subject;

    try {
        const res = await requestJson<{
            message: string;
            subject: string;
            preheader: string | null;
        }>('PUT', updateSubject.url(props.campaignId), {
            subject,
            preheader: result.value?.draft?.preheader || null,
            variant: props.variant,
        });
        toast.success('Asunto y texto de vista previa actualizados.');
        emit('subject', res.subject, res.preheader);
    } catch (e) {
        toast.error((e as Error).message);
    } finally {
        applying.value = null;
    }
};

const insert = () => {
    if (!result.value?.html || !result.value.mjml) {
        return;
    }

    emit('insert', { html: result.value.html, mjml: result.value.mjml });
    open.value = false;
    result.value = null;
};

const copyText = async () => {
    try {
        await navigator.clipboard.writeText(
            textOf(result.value?.html ?? '').trim(),
        );
        toast.success('Texto copiado.');
    } catch {
        toast.error('No se pudo copiar.');
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2"
                    ><Sparkles class="size-4 text-primary" aria-hidden="true" />
                    Redactar con IA</DialogTitle
                >
                <DialogDescription>
                    Un borrador con Smart Brevity: lo más importante primero,
                    por qué importa y una sola llamada a la acción. Nada cambia
                    hasta que lo insertes.
                </DialogDescription>
            </DialogHeader>

            <!-- Form -->
            <form v-if="!result" class="space-y-4" @submit.prevent="generate">
                <fieldset class="flex flex-wrap gap-2">
                    <legend class="sr-only">Punto de partida</legend>
                    <label
                        v-for="m in [
                            { value: 'notes', label: 'A partir de notas' },
                            {
                                value: 'rewrite',
                                label: 'Reescribir el correo actual',
                            },
                        ] as const"
                        :key="m.value"
                        :class="[
                            'cursor-pointer rounded-full border px-3 py-1 text-sm',
                            mode === m.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'hover:bg-muted',
                        ]"
                        ><input
                            v-model="mode"
                            type="radio"
                            name="mode"
                            :value="m.value"
                            class="sr-only"
                        />{{ m.label }}</label
                    >
                </fieldset>

                <div v-if="mode === 'notes'" class="grid gap-1.5">
                    <Label for="draft-notes">Notas</Label>
                    <textarea
                        id="draft-notes"
                        v-model="notes"
                        rows="7"
                        maxlength="8000"
                        required
                        placeholder="Ej.: En noviembre atendimos a 1,200 pacientes en la clínica. Faltan medicinas para diciembre: Q25,000. La colecta cierra el 15 de diciembre…"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-input/30"
                    />
                    <p class="text-xs text-muted-foreground">
                        Puntos sueltos, datos y cifras. El asistente no inventa
                        datos: si falta algo, te lo dirá.
                    </p>
                </div>
                <p v-else class="rounded-lg bg-muted px-3 py-2 text-sm">
                    Se reescribirá el texto que hay ahora en el editor,
                    conservando su mensaje y sus datos.
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="draft-goal">Objetivo</Label>
                        <select
                            id="draft-goal"
                            v-model="goal"
                            :class="selectClass"
                        >
                            <option
                                v-for="g in goals"
                                :key="g.value"
                                :value="g.value"
                            >
                                {{ g.label }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="draft-length">Extensión</Label>
                        <select
                            id="draft-length"
                            v-model="length"
                            :class="selectClass"
                        >
                            <option value="corto">
                                Corto (hasta {{ shortWords }} palabras)
                            </option>
                            <option value="estandar">
                                Estándar (hasta {{ maxWords }} palabras)
                            </option>
                        </select>
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <Label for="draft-cta">Enlace del botón (opcional)</Label>
                    <Input
                        id="draft-cta"
                        v-model="ctaUrl"
                        type="url"
                        inputmode="url"
                        placeholder="https://amigosproobras.org/donar"
                    />
                    <p class="text-xs text-muted-foreground">
                        El asistente escribe el texto del botón; el enlace es
                        siempre el que pongas aquí.
                    </p>
                </div>

                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
                <DialogFooter>
                    <Button type="submit" :disabled="working"
                        ><Loader2
                            v-if="working"
                            class="animate-spin"
                            aria-hidden="true"
                        /><Sparkles v-else aria-hidden="true" />{{
                            working ? 'Redactando…' : 'Redactar'
                        }}</Button
                    >
                </DialogFooter>
            </form>

            <!-- Result -->
            <div v-else-if="draft" class="space-y-4" aria-live="polite">
                <section class="space-y-2" aria-labelledby="d-subjects">
                    <h3 id="d-subjects" class="text-sm font-medium">
                        Asuntos sugeridos
                    </h3>
                    <ul class="space-y-1.5">
                        <li
                            v-for="s in draft.subjects"
                            :key="s"
                            class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                        >
                            <span
                                >{{ s }}
                                <span class="text-xs text-muted-foreground"
                                    >· {{ s.length }} caracteres</span
                                ></span
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                :disabled="applying !== null"
                                @click="useSubject(s)"
                                ><Loader2
                                    v-if="applying === s"
                                    class="animate-spin"
                                    aria-hidden="true"
                                />Usar</Button
                            >
                        </li>
                    </ul>
                    <p
                        v-if="draft.preheader"
                        class="text-xs text-muted-foreground"
                    >
                        Vista previa: {{ draft.preheader }} (se guarda junto con
                        el asunto que elijas)
                    </p>
                </section>

                <section class="space-y-2" aria-labelledby="d-body">
                    <h3
                        id="d-body"
                        class="flex items-center justify-between text-sm font-medium"
                    >
                        Borrador
                        <span class="text-xs font-normal text-muted-foreground"
                            >{{ words }} palabras</span
                        >
                    </h3>
                    <!-- Built by the server from escaped text: no markup from the model. -->
                    <!-- eslint-disable-next-line vue/no-v-html -->
                    <div
                        class="rounded-lg border bg-white p-4 text-[#111827]"
                        v-html="previewHtml"
                    />
                </section>

                <section
                    v-if="draft.editor_notes.length"
                    class="rounded-lg bg-amber-500/10 p-3 text-sm"
                    aria-labelledby="d-notes"
                >
                    <h3 id="d-notes" class="mb-1 font-medium">
                        Para revisar antes de enviar
                    </h3>
                    <ul class="list-disc space-y-1 pl-5">
                        <li v-for="n in draft.editor_notes" :key="n">
                            {{ n }}
                        </li>
                    </ul>
                </section>

                <DialogFooter class="gap-2 sm:justify-between">
                    <Button type="button" variant="ghost" @click="result = null"
                        ><ArrowLeft aria-hidden="true" />Volver a
                        redactar</Button
                    >
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="copyText"
                            ><Copy aria-hidden="true" />Copiar texto</Button
                        >
                        <Button type="button" @click="insert"
                            >Insertar en el correo</Button
                        >
                    </div>
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
