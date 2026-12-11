<script setup lang="ts">
import type { FormDataConvertible } from '@inertiajs/core';
import { Head, router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    ArrowLeft,
    Braces,
    Code,
    LayoutTemplate,
    Save,
    Sparkles,
    X,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import ContentDraftDialog from '@/components/email/ContentDraftDialog.vue';
import ContentReviewPanel from '@/components/email/ContentReviewPanel.vue';
import EmailEditor from '@/components/email/EmailEditor.vue';
import HtmlEditor from '@/components/email/HtmlEditor.vue';
import MergeTagList from '@/components/email/MergeTagList.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Toaster } from '@/components/ui/sonner';
import { Spinner } from '@/components/ui/spinner';
import { useContentReview } from '@/composables/useContentReview';
import { requestJson } from '@/lib/http';
import {
    review,
    reviewContent,
    template as applyTemplate,
} from '@/routes/campaigns';
import { content as contentPage } from '@/routes/campaigns';
import { update as updateContent } from '@/routes/campaigns/content';
import { edit as automationEdit } from '@/routes/automations';
import type { AssistantConfig } from '@/types';

const props = defineProps<{
    campaign: {
        id: number;
        name: string;
        editor: 'visual' | 'html';
        mjml: string | null;
        design: Record<string, unknown> | null;
        html: string | null;
        subject: string | null;
        kind: 'regular' | 'automation';
        review_subject: string;
        review_preheader: string | null;
    };
    assistant: AssistantConfig;
    mergeTagKeys: string[];
    variant: string | null;
    automationId: number | null;
    abContent: boolean;
    mergeTags: { tag: string; label: string }[];
    templates?: { id: number; name: string; editor: string }[];
    library?: {
        key: string;
        name: string;
        description: string;
        smart_brevity?: boolean;
    }[];
}>();

// Full screen, without the side menu (see app.ts): the editor gets the whole window.

const hasContent = !!(props.campaign.html || props.campaign.mjml);
const html = ref(props.campaign.html ?? '');
const visual = ref<InstanceType<typeof EmailEditor> | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);

const save = (then?: () => void) => {
    const content =
        props.campaign.editor === 'visual'
            ? visual.value?.getContent()
            : { html: html.value, mjml: null, design: null };

    if (!content) {
        return;
    }

    const payload: Record<string, FormDataConvertible> = {
        html: content.html,
        mjml: content.mjml,
        design: content.design as unknown as FormDataConvertible,
        variant: props.variant,
    };

    saving.value = true;
    error.value = null;

    requestJson<{ message: string }>(
        'PUT',
        updateContent.url(props.campaign.id),
        payload,
    )
        .then((response) => {
            toast.success(response.message);
            then?.();
        })
        .catch((e: Error) => (error.value = e.message))
        .finally(() => (saving.value = false));
};

const reviewSubject = ref(props.campaign.review_subject);
const reviewPreheader = ref(props.campaign.review_preheader);
const drafting = ref(false);

// Advisory review of what is in the editor right now (never blocks saving).
const assistant = useContentReview({
    url: reviewContent.url(props.campaign.id),
    variant: props.variant,
    subject: () => reviewSubject.value,
    preheader: () => reviewPreheader.value,
    knownTags: props.mergeTagKeys,
    config: props.assistant,
    getHtml: () =>
        props.campaign.editor === 'visual'
            ? (visual.value?.getContent()?.html ?? null)
            : html.value,
});
const {
    config: reviewConfig,
    status: reviewStatus,
    reason: reviewReason,
    pausedReason,
    localFindings,
    aiFindings,
    metrics,
    cached,
    liveAllowed,
    live,
    liveOn,
    smartBrevity,
} = assistant;

watch(html, () => assistant.notifyChange());

if (props.campaign.editor === 'html' && hasContent) {
    assistant.runLocal();
}

/** Puts an AI draft into the editor (not saved until «Guardar»). */
const insertDraft = (content: { html: string; mjml: string }) => {
    if (props.campaign.editor === 'visual') {
        if (!visual.value?.insertMjml(content.mjml)) {
            toast.error('El editor todavía no está listo.');

            return;
        }
    } else {
        html.value = /<\/body>/i.test(html.value)
            ? html.value.replace(/<\/body>/i, `${content.html}\n</body>`)
            : `${html.value}\n${content.html}`;
    }

    assistant.notifyChange();
    toast.success('Borrador insertado. Revísalo y guarda los cambios.');
};

const subjectChanged = (subject: string, preheader: string | null) => {
    reviewSubject.value = subject;
    reviewPreheader.value = preheader;
    assistant.runLocal();
};

const start = (data: { template_id?: number; base?: string }) =>
    router.post(applyTemplate.url(props.campaign.id), data);

const showTags = ref(false);
const backUrl = props.automationId
    ? automationEdit.url(props.automationId)
    : review.url(props.campaign.id);

/** Opened in its own tab from the summary: closing it returns there (which reloads). */
const saveAndClose = () =>
    save(() => {
        window.close();
        setTimeout(() => router.visit(backUrl), 300);
    });
</script>

<template>
    <Head :title="`Diseño · ${campaign.name}`" />
    <Toaster />

    <div class="flex h-dvh flex-col bg-background">
        <header
            class="flex shrink-0 flex-wrap items-center gap-2 border-b px-3 py-2 sm:px-4"
        >
            <Button as-child variant="ghost" size="sm">
                <a :href="backUrl"
                    ><ArrowLeft aria-hidden="true" />{{
                        automationId ? 'Automatización' : 'Resumen'
                    }}</a
                >
            </Button>
            <h1 class="min-w-0 flex-1 truncate text-base font-semibold">
                {{ campaign.name }}
            </h1>
            <nav
                v-if="abContent && hasContent"
                class="flex items-center gap-1"
                aria-label="Versiones de la prueba A/B"
            >
                <a
                    v-for="v in ['A', 'B']"
                    :key="v"
                    :href="
                        contentPage.url(campaign.id, {
                            query: { variant: v === 'B' ? 'B' : undefined },
                        })
                    "
                    :aria-current="(variant ?? 'A') === v ? 'page' : undefined"
                    :class="[
                        'rounded-full border px-3 py-0.5 text-sm',
                        (variant ?? 'A') === v
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted',
                    ]"
                    :title="'Guarda antes de cambiar de versión'"
                    >Versión {{ v }}</a
                >
            </nav>
            <div v-if="hasContent" class="flex flex-wrap gap-2">
                <Button variant="ghost" size="sm" @click="showTags = true"
                    ><Braces aria-hidden="true" />Variables</Button
                >
                <Button
                    v-if="reviewConfig.drafting_available"
                    variant="outline"
                    size="sm"
                    @click="drafting = true"
                    ><Sparkles aria-hidden="true" />Redactar con IA</Button
                >
                <Button
                    variant="secondary"
                    size="sm"
                    :disabled="saving"
                    @click="save()"
                    ><Spinner v-if="saving" /><Save
                        v-else
                        aria-hidden="true"
                    />Guardar</Button
                >
                <Button size="sm" :disabled="saving" @click="saveAndClose"
                    ><X aria-hidden="true" />Guardar y cerrar</Button
                >
            </div>
        </header>
        <p
            v-if="error"
            class="shrink-0 bg-destructive px-4 py-2 text-sm text-white"
            role="alert"
        >
            {{ error }}
        </p>

        <div
            v-if="!hasContent"
            class="flex-1 space-y-6 overflow-y-auto p-4 md:p-6"
        >
            <h2 class="text-xl font-semibold">¿Cómo quieres empezar?</h2>
            <section
                v-if="templates?.length"
                class="space-y-2"
                aria-labelledby="s-mine"
            >
                <h3 id="s-mine" class="font-medium">Tus plantillas</h3>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <button
                        v-for="t in templates"
                        :key="t.id"
                        type="button"
                        class="glass-card p-4 text-left hover:bg-muted/40"
                        @click="start({ template_id: t.id })"
                    >
                        <LayoutTemplate
                            class="mb-2 size-5 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{ t.name }}</span>
                    </button>
                </div>
            </section>
            <section class="space-y-2" aria-labelledby="s-lib">
                <h3 id="s-lib" class="font-medium">Diseños base</h3>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <button
                        v-for="t in library ?? []"
                        :key="t.key"
                        type="button"
                        class="glass-card p-4 text-left hover:bg-muted/40"
                        @click="start({ base: t.key })"
                    >
                        <span class="flex items-center gap-2 font-medium"
                            >{{ t.name
                            }}<span
                                v-if="t.smart_brevity"
                                class="rounded-full bg-primary/15 px-2 text-[11px] font-medium text-primary"
                                >Smart Brevity</span
                            ></span
                        >
                        <span class="text-sm text-muted-foreground">{{
                            t.description
                        }}</span>
                    </button>
                    <button
                        type="button"
                        class="glass-card p-4 text-left hover:bg-muted/40"
                        @click="start({ base: 'html' })"
                    >
                        <span class="flex items-center gap-1.5 font-medium"
                            ><Code class="size-4" aria-hidden="true" />Código
                            HTML</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >Pega o escribe tu propio HTML.</span
                        >
                    </button>
                </div>
            </section>
        </div>

        <template v-else>
            <!-- The editor takes the window; the review stays minimized at the bottom. -->
            <main class="min-h-0 flex-1">
                <EmailEditor
                    v-if="campaign.editor === 'visual'"
                    ref="visual"
                    class="min-h-0! rounded-none! border-0!"
                    :mjml="campaign.mjml"
                    :design="campaign.design"
                    @ready="assistant.runLocal()"
                    @change="assistant.notifyChange()"
                />
                <div v-else class="h-full overflow-y-auto p-4">
                    <HtmlEditor v-model="html" />
                </div>
            </main>
            <ContentReviewPanel
                class="max-h-[45vh] shrink-0 rounded-none border-x-0 border-b-0"
                collapsed
                :config="reviewConfig"
                :status="reviewStatus"
                :reason="reviewReason"
                :paused-reason="pausedReason"
                :local-findings="localFindings"
                :ai-findings="aiFindings"
                :metrics="metrics"
                :cached="cached"
                :live-allowed="liveAllowed"
                :live="live"
                :live-on="liveOn"
                :smart-brevity="smartBrevity"
                @update:live-on="assistant.setLive"
                @update:smart-brevity="(v) => (smartBrevity = v)"
                @review-now="assistant.review(true)"
            />
            <ContentDraftDialog
                v-model:open="drafting"
                :campaign-id="campaign.id"
                :variant="variant"
                :max-words="reviewConfig.smart_brevity_max_words"
                :get-html="assistant.getHtml"
                @insert="insertDraft"
                @subject="subjectChanged"
            />
            <Dialog v-model:open="showTags">
                <DialogContent class="sm:max-w-2xl">
                    <DialogHeader
                        ><DialogTitle
                            >Variables de personalización</DialogTitle
                        ></DialogHeader
                    >
                    <MergeTagList :tags="mergeTags" open />
                    <p class="text-sm text-muted-foreground">
                        Si no incluyes {{ '{' + '{ enlace_baja }' + '}' }}, se
                        agrega automáticamente un pie con la dirección física y
                        los enlaces de baja y preferencias.
                    </p>
                </DialogContent>
            </Dialog>
        </template>
    </div>
</template>
