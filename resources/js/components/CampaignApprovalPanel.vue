<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Clock,
    MessageSquare,
    RotateCcw,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BrevityScore from '@/components/email/BrevityScore.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useFormat } from '@/composables/useFormat';
import approvalRoutes from '@/routes/campaigns/approval';
import { store as storeComment } from '@/routes/campaigns/comments';

export type ApprovalState = {
    required: boolean;
    status: 'pending' | 'approved' | 'changes_requested' | null;
    approved: boolean;
    requested_by: string | null;
    requested_at: string | null;
    approved_by: string | null;
    approved_at: string | null;
    can_request: boolean;
    can_approve: boolean;
    is_own: boolean;
    can_comment: boolean;
};

export type CampaignCommentItem = {
    id: number;
    kind:
        | 'comment'
        | 'requested'
        | 'approved'
        | 'changes_requested'
        | 'invalidated';
    body: string | null;
    author: string | null;
    created_at: string | null;
};

/**
 * Approval and conversation of a campaign in the review step.
 */
const props = defineProps<{
    campaignId: number;
    approval: ApprovalState;
    comments: CampaignCommentItem[];
    brevityScore: number | null;
}>();

const { dateTime } = useFormat();
const note = ref('');
const busy = ref<string | null>(null);
const errors = ref<Record<string, string>>({});

const status = computed(() => {
    const a = props.approval;

    if (a.approved) {
        return {
            icon: CheckCircle2,
            tone: 'text-emerald-600 dark:text-emerald-400',
            text: `Aprobada por ${a.approved_by ?? '—'}`,
        };
    }

    if (a.status === 'pending') {
        return {
            icon: Clock,
            tone: 'text-amber-600 dark:text-amber-400',
            text: `Esperando aprobación${a.requested_by ? ` (la pidió ${a.requested_by})` : ''}`,
        };
    }

    if (a.status === 'changes_requested') {
        return {
            icon: RotateCcw,
            tone: 'text-destructive',
            text: 'Se pidieron cambios',
        };
    }

    return {
        icon: ShieldCheck,
        tone: 'text-muted-foreground',
        text: a.required
            ? 'Sin aprobar: hace falta para enviar'
            : 'Sin aprobación (opcional en esta organización)',
    };
});

const EVENTS: Record<CampaignCommentItem['kind'], string> = {
    comment: '',
    requested: 'pidió la aprobación',
    approved: 'aprobó la campaña',
    changes_requested: 'pidió cambios',
    invalidated: 'Aprobación anulada',
};

const post = (key: string, url: string, data: Record<string, string>) => {
    busy.value = key;
    errors.value = {};
    router.post(url, data, {
        preserveScroll: true,
        onSuccess: () => (note.value = ''),
        onError: (e) => (errors.value = e),
        onFinish: () => (busy.value = null),
    });
};

const requestApproval = () =>
    post('request', approvalRoutes.request.url(props.campaignId), {
        note: note.value,
    });
const approve = () =>
    post('approve', approvalRoutes.approve.url(props.campaignId), {
        note: note.value,
    });
const requestChanges = () =>
    post('changes', approvalRoutes.changes.url(props.campaignId), {
        note: note.value,
    });
const comment = () =>
    post('comment', storeComment.url(props.campaignId), {
        body: note.value,
    });
</script>

<template>
    <section class="space-y-4 glass-card p-4" aria-labelledby="s-approval">
        <div class="flex items-start justify-between gap-3">
            <div class="space-y-1">
                <h2 id="s-approval" class="font-medium">
                    Aprobación y comentarios
                </h2>
                <p
                    class="flex items-center gap-1.5 text-sm"
                    :class="status.tone"
                    aria-live="polite"
                >
                    <component
                        :is="status.icon"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />{{ status.text }}
                </p>
                <p
                    v-if="approval.approved && approval.approved_at"
                    class="text-xs text-muted-foreground"
                >
                    {{ dateTime(approval.approved_at) }}. Si cambias el asunto,
                    el remitente o el contenido, habrá que aprobarla de nuevo.
                </p>
            </div>
            <BrevityScore
                v-if="brevityScore !== null"
                compact
                :score="brevityScore"
            />
        </div>

        <!-- Timeline -->
        <ol
            v-if="comments.length"
            class="max-h-80 space-y-3 overflow-y-auto pr-1"
            aria-label="Historial de la campaña"
        >
            <li v-for="c in comments" :key="c.id" class="flex gap-2 text-sm">
                <MessageSquare
                    v-if="c.kind === 'comment'"
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <CheckCircle2
                    v-else-if="c.kind === 'approved'"
                    class="mt-0.5 size-4 shrink-0 text-emerald-600"
                    aria-hidden="true"
                />
                <RotateCcw
                    v-else-if="
                        c.kind === 'changes_requested' ||
                        c.kind === 'invalidated'
                    "
                    class="mt-0.5 size-4 shrink-0 text-amber-600"
                    aria-hidden="true"
                />
                <Clock
                    v-else
                    class="mt-0.5 size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-muted-foreground">
                        <span class="font-medium text-foreground">{{
                            c.author ??
                            (c.kind === 'invalidated'
                                ? 'Sistema'
                                : 'Usuario eliminado')
                        }}</span>
                        <template
                            v-if="
                                c.kind !== 'comment' && c.kind !== 'invalidated'
                            "
                        >
                            {{ EVENTS[c.kind] }}</template
                        >
                        <template v-if="c.created_at">
                            · {{ dateTime(c.created_at) }}</template
                        >
                    </p>
                    <p v-if="c.body" class="break-words whitespace-pre-line">
                        {{ c.body }}
                    </p>
                </div>
            </li>
        </ol>
        <p v-else class="text-sm text-muted-foreground">
            Sin comentarios todavía.
        </p>

        <!-- Write -->
        <form
            v-if="approval.can_comment"
            class="space-y-2"
            @submit.prevent="comment"
        >
            <Label for="approval-note" class="sr-only">Comentario o nota</Label>
            <textarea
                id="approval-note"
                v-model="note"
                rows="3"
                maxlength="2000"
                placeholder="Escribe un comentario, una nota para quien aprueba o qué cambiar…"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-input/30"
            />
            <InputError
                :message="errors.body ?? errors.note ?? errors.approval"
            />
            <div class="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    size="sm"
                    variant="secondary"
                    :disabled="busy !== null || !note.trim()"
                    >Comentar</Button
                >
                <Button
                    v-if="approval.can_request"
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="busy !== null"
                    @click="requestApproval"
                    >Pedir aprobación</Button
                >
                <template v-if="approval.can_approve">
                    <Button
                        type="button"
                        size="sm"
                        :disabled="busy !== null"
                        @click="approve"
                        ><CheckCircle2 aria-hidden="true" />Aprobar</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="busy !== null || !note.trim()"
                        :title="
                            note.trim() ? '' : 'Escribe qué hay que cambiar'
                        "
                        @click="requestChanges"
                        >Pedir cambios</Button
                    >
                </template>
            </div>
            <p
                v-if="
                    approval.is_own &&
                    !approval.approved &&
                    approval.status === 'pending'
                "
                class="text-xs text-muted-foreground"
            >
                Otra persona con permiso de aprobación debe revisarla: nadie
                aprueba su propia campaña.
            </p>
        </form>
    </section>
</template>
