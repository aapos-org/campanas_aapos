<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarClock,
    CheckCircle2,
    ExternalLink,
    Info,
    Monitor,
    Palette,
    Send,
    Smartphone,
    XCircle,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import CampaignController from '@/actions/App/Http/Controllers/Campaigns/CampaignController';
import CampaignApprovalPanel from '@/components/CampaignApprovalPanel.vue';
import type {
    ApprovalState,
    CampaignCommentItem,
} from '@/components/CampaignApprovalPanel.vue';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import SummarySection from '@/components/campaigns/SummarySection.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    content,
    index,
    preview,
    review,
    unschedule,
    update,
} from '@/routes/campaigns';
import type { CampaignDetail } from '@/types';

type Options = {
    audiences: { id: number; name: string }[];
    tags: { id: number; name: string }[];
    segments: { id: number; name: string; audience_id: number }[];
    connections: {
        id: number;
        name: string;
        driver_label: string;
        from_email: string;
        status: string;
        daily_limit: number | null;
    }[];
};

const props = defineProps<{
    campaign: CampaignDetail;
    options: Options | null;
    hasContent: boolean;
    contentEditable: boolean;
    checks: {
        key: string;
        status: 'ok' | 'warning' | 'error';
        message: string;
    }[];
    blocked: boolean;
    linksChecked: boolean;
    canSend: boolean;
    canManage: boolean;
    timezone: string;
    scheduledAt: string | null;
    brevityScore: number | null;
    approval: ApprovalState;
    comments: CampaignCommentItem[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Campañas', href: index() }] },
});

// ---- In-place editing: one form with every setting, saved as a whole. ----
const fromProps = () => {
    const c = props.campaign;
    const b = c.variants.find((v) => v.label === 'B');

    return {
        name: c.name,
        subject: c.subject ?? '',
        preheader: c.preheader ?? '',
        from_name: c.from_name ?? '',
        from_email: c.from_email ?? '',
        reply_to: c.reply_to ?? '',
        recipient_source: c.recipient_source,
        pasted_emails: c.pasted_emails.join('\n'),
        audience_id: c.audience_id ? String(c.audience_id) : '',
        tag_ids: [...c.tag_ids],
        segment_id: c.segment_id ? String(c.segment_id) : '',
        ab_type: c.ab_type ?? '',
        ab_sample_percent: String(c.ab_sample_percent ?? 20),
        ab_metric: c.ab_metric ?? 'clicks',
        ab_wait_hours: String(c.ab_wait_hours ?? 4),
        variant_b_subject: b?.subject ?? '',
        variant_b_from_name: b?.from_name ?? '',
        mail_connection_id: c.mail_connection_id
            ? String(c.mail_connection_id)
            : '',
        rate_per_minute: c.rate_per_minute ? String(c.rate_per_minute) : '',
        track_opens: c.track_opens,
        track_clicks: c.track_clicks,
        ga_tracking: c.ga_tracking,
        ga_title: c.ga_title ?? '',
    };
};

const form = reactive(fromProps());
const errors = ref<Record<string, string>>({});
const editing = ref<string | null>(null);
const saving = ref(false);
const options = computed<Options>(
    () =>
        props.options ?? {
            audiences: [],
            tags: [],
            segments: [],
            connections: [],
        },
);
const canEdit = computed(() => props.canManage && props.options !== null);

watch(
    () => props.campaign,
    () => {
        if (editing.value === null) {
            Object.assign(form, fromProps());
        }
    },
);

const startEditing = (section: string) => {
    Object.assign(form, fromProps());
    errors.value = {};
    editing.value = section;
};
const cancel = () => {
    Object.assign(form, fromProps());
    errors.value = {};
    editing.value = null;
};

const save = () => {
    router.put(
        update.url(props.campaign.id),
        {
            ...form,
            audience_id: form.audience_id ? Number(form.audience_id) : null,
            mail_connection_id: form.mail_connection_id
                ? Number(form.mail_connection_id)
                : null,
            rate_per_minute: form.rate_per_minute
                ? Number(form.rate_per_minute)
                : null,
            subject: form.subject || null,
            preheader: form.preheader || null,
            from_name: form.from_name || null,
            from_email: form.from_email || null,
            reply_to: form.reply_to || null,
            segment_id: form.segment_id ? Number(form.segment_id) : null,
            ab_type: form.ab_type || null,
            ab_sample_percent: form.ab_type
                ? Number(form.ab_sample_percent)
                : null,
            ab_metric: form.ab_type ? form.ab_metric : null,
            ab_wait_hours: form.ab_type ? Number(form.ab_wait_hours) : null,
            variant_b_subject: form.variant_b_subject || null,
            variant_b_from_name: form.variant_b_from_name || null,
            ga_title: form.ga_title.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
            onError: (e) => (errors.value = e),
            onSuccess: () => {
                errors.value = {};
                editing.value = null;
                Object.assign(form, fromProps());
            },
        },
    );
};

const audienceSegments = computed(() =>
    options.value.segments.filter(
        (sg) => String(sg.audience_id) === form.audience_id,
    ),
);
watch(
    () => form.audience_id,
    () => {
        if (
            !audienceSegments.value.some(
                (sg) => String(sg.id) === form.segment_id,
            )
        ) {
            form.segment_id = '';
        }
    },
);
const toggleTag = (id: number) => {
    form.tag_ids = form.tag_ids.includes(id)
        ? form.tag_ids.filter((t) => t !== id)
        : [...form.tag_ids, id];
};
const connection = computed(() =>
    options.value.connections.find(
        (c) => String(c.id) === form.mail_connection_id,
    ),
);
const fromDomainMismatch = computed(() => {
    const a = form.from_email.split('@')[1]?.toLowerCase();
    const b = connection.value?.from_email.split('@')[1]?.toLowerCase();
    return !!a && !!b && a !== b;
});

const pastedCount = computed(
    () =>
        new Set(
            (
                form.pasted_emails.match(/[^\s,;<>"'()]+@[^\s,;<>"'()]+/g) ?? []
            ).map((e) => e.toLowerCase()),
        ).size,
);
const pasted = computed(() => props.campaign.recipient_source === 'pasted');

// ---- Summaries shown when a section is closed. ----
const check = (key: string) => props.checks.find((c) => c.key === key);
const recipients = computed(() => check('recipients'));
const tagNames = computed(() =>
    options.value.tags
        .filter((t) => props.campaign.tag_ids.includes(t.id))
        .map((t) => t.name),
);
const abLabel = computed(
    () =>
        ({
            subject: 'el asunto',
            from_name: 'el nombre del remitente',
            content: 'el contenido',
        })[props.campaign.ab_type ?? 'subject'],
);

// ---- Content preview. ----
const device = ref<'desktop' | 'mobile'>('desktop');
// The design opens in its own tab: coming back refreshes the summary and the preview.
const designOpened = ref(false);
const previewKey = ref(0);
const refreshAfterDesign = () => {
    if (!designOpened.value || editing.value !== null) {
        return;
    }

    designOpened.value = false;
    router.reload({ onSuccess: () => previewKey.value++ });
};
onMounted(() => window.addEventListener('focus', refreshAfterDesign));
onBeforeUnmount(() => window.removeEventListener('focus', refreshAfterDesign));
const checkingLinks = ref(false);
const checkLinks = () =>
    router.get(
        review.url(props.campaign.id),
        { enlaces: 1 },
        {
            preserveScroll: true,
            onStart: () => (checkingLinks.value = true),
            onFinish: () => (checkingLinks.value = false),
        },
    );

// ---- Send time and sending. ----
const isScheduled = computed(() => props.campaign.status === 'scheduled');
const when = ref<'now' | 'later'>(isScheduled.value ? 'later' : 'now');
const scheduledAt = ref(props.scheduledAt ?? '');
const confirmation = ref('');
const scheduledLabel = computed(() =>
    props.campaign.scheduled_at
        ? new Date(props.campaign.scheduled_at).toLocaleString('es-GT', {
              dateStyle: 'full',
              timeStyle: 'short',
              timeZone: props.timezone,
          })
        : null,
);
const removeSchedule = () =>
    router.post(
        unschedule.url(props.campaign.id),
        {},
        { preserveScroll: true },
    );
</script>

<template>
    <Head :title="campaign.name" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-semibold">{{ campaign.name }}</h1>
            <CampaignStatusBadge
                :status="campaign.status"
                :label="campaign.status_label"
            />
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div class="space-y-4">
                <!-- Para -->
                <SummarySection
                    id="to"
                    title="Para"
                    :complete="recipients?.status === 'ok'"
                    :editing="editing === 'to'"
                    :can-edit="canEdit"
                    :saving="saving"
                    @edit="startEditing('to')"
                    @cancel="cancel"
                    @save="save"
                >
                    <template #summary>
                        <template v-if="pasted">
                            <p class="text-foreground">
                                Destinatarios pegados:
                                {{ campaign.pasted_emails.length }} correos
                            </p>
                            <p class="truncate">
                                {{
                                    campaign.pasted_emails
                                        .slice(0, 3)
                                        .join(', ')
                                }}{{
                                    campaign.pasted_emails.length > 3 ? '…' : ''
                                }}
                            </p>
                        </template>
                        <p v-else class="text-foreground">
                            {{ campaign.audience ?? 'Sin audiencia' }}
                            <template v-if="campaign.segment">
                                · Segmento: {{ campaign.segment }}</template
                            >
                            <template v-if="tagNames.length">
                                · Etiquetas: {{ tagNames.join(', ') }}</template
                            >
                        </p>
                        <p>{{ recipients?.message }}</p>
                    </template>
                    <template #form>
                        <fieldset class="flex flex-wrap gap-4 text-sm">
                            <legend class="sr-only">A quién se envía</legend>
                            <label class="flex items-center gap-2"
                                ><input
                                    v-model="form.recipient_source"
                                    type="radio"
                                    value="audience"
                                    class="size-4"
                                />Una audiencia</label
                            >
                            <label class="flex items-center gap-2"
                                ><input
                                    v-model="form.recipient_source"
                                    type="radio"
                                    value="pasted"
                                    class="size-4"
                                />Pegar correos</label
                            >
                        </fieldset>
                        <div
                            v-if="form.recipient_source === 'pasted'"
                            class="grid gap-1.5"
                        >
                            <Label for="pasted"
                                >Correos de los destinatarios</Label
                            >
                            <textarea
                                id="pasted"
                                v-model="form.pasted_emails"
                                rows="6"
                                class="w-full rounded-md border bg-transparent px-3 py-2 font-mono text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                placeholder="ana@ejemplo.org, luis@ejemplo.org"
                            />
                            <p class="text-xs text-muted-foreground">
                                {{ pastedCount }} correos · Separados por comas,
                                punto y coma o saltos de línea. Hasta 1,000. No
                                se guardan como contactos; si alguien se da de
                                baja, no vuelve a recibir correos de la
                                organización. Se omiten los que ya se dieron de
                                baja, rebotaron o se quejaron.
                            </p>
                            <InputError :message="errors.pasted_emails" />
                        </div>
                        <template v-else>
                            <div class="grid gap-1.5 sm:max-w-sm">
                                <Label for="audience">Audiencia</Label>
                                <NativeSelect
                                    id="audience"
                                    v-model="form.audience_id"
                                >
                                    <option value="">— Elige —</option>
                                    <option
                                        v-for="a in options.audiences"
                                        :key="a.id"
                                        :value="String(a.id)"
                                    >
                                        {{ a.name }}
                                    </option>
                                </NativeSelect>
                                <InputError :message="errors.audience_id" />
                            </div>
                            <div
                                v-if="audienceSegments.length"
                                class="grid gap-1.5 sm:max-w-sm"
                            >
                                <Label for="segment">Segmento (opcional)</Label>
                                <NativeSelect
                                    id="segment"
                                    v-model="form.segment_id"
                                >
                                    <option value="">Toda la audiencia</option>
                                    <option
                                        v-for="sg in audienceSegments"
                                        :key="sg.id"
                                        :value="String(sg.id)"
                                    >
                                        {{ sg.name }}
                                    </option>
                                </NativeSelect>
                                <InputError :message="errors.segment_id" />
                            </div>
                            <fieldset
                                v-if="options.tags.length"
                                class="grid gap-2"
                            >
                                <legend class="text-sm font-medium">
                                    Solo contactos con alguna de estas etiquetas
                                    (opcional)
                                </legend>
                                <div
                                    class="flex max-h-48 flex-wrap gap-2 overflow-y-auto"
                                >
                                    <button
                                        v-for="t in options.tags"
                                        :key="t.id"
                                        type="button"
                                        :aria-pressed="
                                            form.tag_ids.includes(t.id)
                                        "
                                        :class="[
                                            'rounded-full border px-3 py-1 text-sm',
                                            form.tag_ids.includes(t.id)
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'hover:bg-muted',
                                        ]"
                                        @click="toggleTag(t.id)"
                                    >
                                        {{ t.name }}
                                    </button>
                                </div>
                            </fieldset>
                            <p class="text-sm text-muted-foreground">
                                Solo reciben la campaña los contactos suscritos.
                                Las bajas, rebotes y quejas se excluyen siempre.
                            </p>
                        </template>
                    </template>
                </SummarySection>

                <!-- De -->
                <SummarySection
                    id="from"
                    title="De"
                    :complete="!!campaign.from_email && !!campaign.connection"
                    :editing="editing === 'from'"
                    :can-edit="canEdit"
                    :saving="saving"
                    @edit="startEditing('from')"
                    @cancel="cancel"
                    @save="save"
                >
                    <template #summary>
                        <p class="text-foreground">
                            {{ campaign.from_name ?? 'Sin nombre' }}
                            <span class="text-muted-foreground"
                                >&lt;{{
                                    campaign.from_email ?? 'sin correo'
                                }}&gt;</span
                            >
                        </p>
                        <p v-if="campaign.reply_to">
                            Respuestas a {{ campaign.reply_to }}
                        </p>
                        <p>
                            Conexión:
                            {{ campaign.connection ?? 'sin elegir' }}
                        </p>
                    </template>
                    <template #form>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-1.5">
                                <Label for="from_name">Nombre</Label>
                                <Input
                                    id="from_name"
                                    v-model="form.from_name"
                                    maxlength="100"
                                />
                                <InputError :message="errors.from_name" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="from_email">Correo</Label>
                                <Input
                                    id="from_email"
                                    v-model="form.from_email"
                                    type="email"
                                />
                                <InputError :message="errors.from_email" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="reply_to"
                                    >Responder a (opcional)</Label
                                >
                                <Input
                                    id="reply_to"
                                    v-model="form.reply_to"
                                    type="email"
                                />
                                <InputError :message="errors.reply_to" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="connection"
                                    >Conexión de envío</Label
                                >
                                <NativeSelect
                                    id="connection"
                                    v-model="form.mail_connection_id"
                                >
                                    <option value="">— Elige —</option>
                                    <option
                                        v-for="c in options.connections"
                                        :key="c.id"
                                        :value="String(c.id)"
                                    >
                                        {{ c.name }} ({{ c.driver_label }}){{
                                            c.status !== 'active'
                                                ? ' · sin verificar'
                                                : ''
                                        }}
                                    </option>
                                </NativeSelect>
                                <InputError
                                    :message="errors.mail_connection_id"
                                />
                            </div>
                        </div>
                        <Alert v-if="fromDomainMismatch">
                            <Info />
                            <AlertDescription
                                >El correo del remitente usa otro dominio que la
                                conexión ({{ connection?.from_email }}). Si ese
                                dominio no está verificado en el proveedor, los
                                correos pueden ir a spam o ser
                                rechazados.</AlertDescription
                            >
                        </Alert>
                    </template>
                </SummarySection>

                <!-- Asunto -->
                <SummarySection
                    id="subject"
                    title="Asunto"
                    :complete="!!campaign.subject"
                    :editing="editing === 'subject'"
                    :can-edit="canEdit"
                    :saving="saving"
                    @edit="startEditing('subject')"
                    @cancel="cancel"
                    @save="save"
                >
                    <template #summary>
                        <p class="text-foreground">
                            {{ campaign.subject ?? 'Sin asunto' }}
                        </p>
                        <p v-if="campaign.preheader">
                            Vista previa: {{ campaign.preheader }}
                        </p>
                        <p v-if="campaign.ab_type">
                            Prueba A/B de {{ abLabel }}.
                        </p>
                    </template>
                    <template #form>
                        <div class="grid gap-1.5">
                            <Label for="subject">Asunto</Label>
                            <Input
                                id="subject"
                                v-model="form.subject"
                                maxlength="200"
                                placeholder='Ej.: {{ nombre | "Hola" }}, estas son las novedades'
                            />
                            <p class="text-xs text-muted-foreground">
                                {{ form.subject.length }}/200 · Se recomiendan
                                menos de 60 caracteres. Admite variables como
                                {{ '{' + '{ nombre }' + '}' }}.
                            </p>
                            <InputError :message="errors.subject" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="preheader">Texto de vista previa</Label>
                            <Input
                                id="preheader"
                                v-model="form.preheader"
                                maxlength="200"
                                placeholder="Aparece junto al asunto en la bandeja de entrada"
                            />
                            <InputError :message="errors.preheader" />
                        </div>
                        <fieldset class="grid gap-4 rounded-lg border p-3">
                            <legend class="px-1 text-sm font-medium">
                                Prueba A/B (opcional)
                            </legend>
                            <div class="grid gap-1.5 sm:max-w-sm">
                                <Label for="ab_type"
                                    >¿Qué quieres probar?</Label
                                >
                                <NativeSelect
                                    id="ab_type"
                                    v-model="form.ab_type"
                                >
                                    <option value="">
                                        No hacer prueba A/B
                                    </option>
                                    <option value="subject">El asunto</option>
                                    <option value="from_name">
                                        El nombre del remitente
                                    </option>
                                    <option value="content">
                                        El contenido
                                    </option>
                                </NativeSelect>
                            </div>
                            <template v-if="form.ab_type">
                                <div
                                    v-if="form.ab_type === 'subject'"
                                    class="grid gap-1.5"
                                >
                                    <Label for="vb_subject"
                                        >Asunto de la versión B</Label
                                    >
                                    <Input
                                        id="vb_subject"
                                        v-model="form.variant_b_subject"
                                        maxlength="200"
                                    />
                                    <InputError
                                        :message="errors.variant_b_subject"
                                    />
                                </div>
                                <div
                                    v-if="form.ab_type === 'from_name'"
                                    class="grid gap-1.5 sm:max-w-sm"
                                >
                                    <Label for="vb_from"
                                        >Remitente de la versión B</Label
                                    >
                                    <Input
                                        id="vb_from"
                                        v-model="form.variant_b_from_name"
                                        maxlength="100"
                                    />
                                    <InputError
                                        :message="errors.variant_b_from_name"
                                    />
                                </div>
                                <p
                                    v-if="form.ab_type === 'content'"
                                    class="text-sm text-muted-foreground"
                                >
                                    Al guardar podrás diseñar la versión B desde
                                    «Contenido».
                                </p>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div class="grid gap-1.5">
                                        <Label for="ab_pct"
                                            >Tamaño de la muestra (%)</Label
                                        >
                                        <Input
                                            id="ab_pct"
                                            v-model="form.ab_sample_percent"
                                            type="number"
                                            min="10"
                                            max="50"
                                        />
                                        <InputError
                                            :message="errors.ab_sample_percent"
                                        />
                                    </div>
                                    <div class="grid gap-1.5">
                                        <Label for="ab_metric"
                                            >Gana la versión con más</Label
                                        >
                                        <NativeSelect
                                            id="ab_metric"
                                            v-model="form.ab_metric"
                                        >
                                            <option value="clicks">
                                                clics
                                            </option>
                                            <option value="opens">
                                                aperturas
                                            </option>
                                        </NativeSelect>
                                    </div>
                                    <div class="grid gap-1.5">
                                        <Label for="ab_wait"
                                            >Esperar (horas)</Label
                                        >
                                        <Input
                                            id="ab_wait"
                                            v-model="form.ab_wait_hours"
                                            type="number"
                                            min="1"
                                            max="72"
                                        />
                                        <InputError
                                            :message="errors.ab_wait_hours"
                                        />
                                    </div>
                                </div>
                            </template>
                        </fieldset>
                    </template>
                </SummarySection>

                <!-- Hora de envío -->
                <SummarySection
                    id="when"
                    title="Hora de envío"
                    :complete="when === 'now' || !!scheduledAt"
                    :editing="false"
                    :can-edit="false"
                >
                    <template #summary>
                        <template v-if="isScheduled">
                            <p class="text-foreground">
                                Programada para el {{ scheduledLabel }}.
                            </p>
                            <p>Para cambiar la hora, quita la programación.</p>
                        </template>
                        <template v-else-if="canSend">
                            <fieldset class="mt-2 flex flex-wrap gap-4">
                                <legend class="sr-only">Cuándo enviar</legend>
                                <label
                                    class="flex items-center gap-2 text-foreground"
                                    ><input
                                        v-model="when"
                                        type="radio"
                                        value="now"
                                        class="size-4"
                                    />Enviar ahora</label
                                >
                                <label
                                    class="flex items-center gap-2 text-foreground"
                                    ><input
                                        v-model="when"
                                        type="radio"
                                        value="later"
                                        class="size-4"
                                    />Programar</label
                                >
                            </fieldset>
                            <div
                                v-if="when === 'later'"
                                class="mt-3 grid gap-1.5 sm:max-w-xs"
                            >
                                <Label for="scheduled" class="text-foreground"
                                    >Fecha y hora ({{ timezone }})</Label
                                >
                                <Input
                                    id="scheduled"
                                    v-model="scheduledAt"
                                    type="datetime-local"
                                />
                            </div>
                        </template>
                        <p v-else>Tu rol no permite enviar ni programar.</p>
                    </template>
                    <template #action>
                        <Button
                            v-if="isScheduled && canSend"
                            variant="outline"
                            size="sm"
                            class="shrink-0"
                            @click="removeSchedule"
                            ><CalendarClock aria-hidden="true" />Quitar
                            programación</Button
                        >
                    </template>
                </SummarySection>

                <!-- Contenido -->
                <SummarySection
                    id="content"
                    title="Contenido"
                    :complete="hasContent"
                    :editing="false"
                    :can-edit="false"
                >
                    <template #summary>
                        <p v-if="!hasContent">
                            Todavía no hay diseño. Elige una plantilla o empieza
                            desde un diseño base.
                        </p>
                        <p v-else-if="campaign.ab_type === 'content'">
                            Prueba A/B del contenido: diseña las versiones A y
                            B.
                        </p>
                    </template>
                    <template #action>
                        <Button
                            v-if="canManage && contentEditable"
                            as-child
                            size="sm"
                            class="shrink-0"
                        >
                            <a
                                :href="content.url(campaign.id)"
                                target="_blank"
                                @click="designOpened = true"
                                ><Palette aria-hidden="true" />{{
                                    hasContent
                                        ? 'Editar diseño'
                                        : 'Diseñar el correo'
                                }}<ExternalLink
                                    class="size-3.5 opacity-70"
                                    aria-label="(se abre en otra pestaña)"
                            /></a>
                        </Button>
                    </template>
                </SummarySection>
                <div v-if="hasContent" class="space-y-2 sm:pl-8">
                    <div class="flex flex-wrap items-center justify-between">
                        <p class="text-sm text-muted-foreground">
                            Vista previa con datos de ejemplo
                        </p>
                        <div
                            class="flex gap-1"
                            role="group"
                            aria-label="Tamaño de la vista previa"
                        >
                            <Button
                                size="sm"
                                :variant="
                                    device === 'desktop' ? 'secondary' : 'ghost'
                                "
                                :aria-pressed="device === 'desktop'"
                                @click="device = 'desktop'"
                                ><Monitor
                                    aria-hidden="true"
                                />Escritorio</Button
                            >
                            <Button
                                size="sm"
                                :variant="
                                    device === 'mobile' ? 'secondary' : 'ghost'
                                "
                                :aria-pressed="device === 'mobile'"
                                @click="device = 'mobile'"
                                ><Smartphone aria-hidden="true" />Móvil</Button
                            >
                            <Button as-child size="sm" variant="ghost">
                                <a
                                    :href="preview.url(campaign.id)"
                                    target="_blank"
                                    rel="noopener"
                                    ><ExternalLink aria-hidden="true" />Abrir</a
                                >
                            </Button>
                        </div>
                    </div>
                    <iframe
                        :key="previewKey"
                        :src="preview.url(campaign.id)"
                        sandbox=""
                        title="Vista previa del correo"
                        :class="[
                            'mx-auto block h-[560px] rounded border bg-white transition-all',
                            device === 'mobile'
                                ? 'w-[375px] max-w-full'
                                : 'w-full',
                        ]"
                    />
                </div>

                <!-- Configuración -->
                <SummarySection
                    id="settings"
                    title="Configuración"
                    :complete="true"
                    :editing="editing === 'settings'"
                    :can-edit="canEdit"
                    :saving="saving"
                    @edit="startEditing('settings')"
                    @cancel="cancel"
                    @save="save"
                >
                    <template #summary>
                        <p>
                            {{
                                [
                                    campaign.track_opens
                                        ? 'Mide aperturas'
                                        : null,
                                    campaign.track_clicks ? 'mide clics' : null,
                                    campaign.ga_tracking
                                        ? `Google Analytics (${campaign.ga_title || campaign.ga_default_title})`
                                        : null,
                                    campaign.rate_per_minute
                                        ? `${campaign.rate_per_minute} correos por minuto`
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ') || 'Sin seguimiento'
                            }}
                        </p>
                    </template>
                    <template #form>
                        <div class="grid gap-1.5 sm:max-w-md">
                            <Label for="name">Nombre interno</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                maxlength="150"
                                required
                            />
                            <InputError :message="errors.name" />
                        </div>
                        <div class="grid gap-1.5 sm:max-w-xs">
                            <Label for="rate"
                                >Velocidad máxima (correos por minuto,
                                opcional)</Label
                            >
                            <Input
                                id="rate"
                                v-model="form.rate_per_minute"
                                type="number"
                                min="1"
                                placeholder="Sin límite"
                            />
                            <InputError :message="errors.rate_per_minute" />
                        </div>
                        <label class="flex items-center gap-2 text-sm"
                            ><Checkbox
                                :model-value="form.track_opens"
                                @update:model-value="
                                    (v) => (form.track_opens = v === true)
                                "
                            />Medir aperturas (píxel invisible)</label
                        >
                        <label class="flex items-center gap-2 text-sm"
                            ><Checkbox
                                :model-value="form.track_clicks"
                                @update:model-value="
                                    (v) => (form.track_clicks = v === true)
                                "
                            />Medir clics en los enlaces</label
                        >
                        <div class="space-y-2">
                            <label class="flex items-start gap-2 text-sm"
                                ><Checkbox
                                    class="mt-0.5"
                                    :model-value="form.ga_tracking"
                                    @update:model-value="
                                        (v) => (form.ga_tracking = v === true)
                                    "
                                /><span
                                    >Seguimiento de Google Analytics
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >Agrega utm_source (la audiencia),
                                        utm_medium (email) y utm_campaign a los
                                        enlaces de tu sitio.</span
                                    ></span
                                ></label
                            >
                            <div
                                v-if="form.ga_tracking"
                                class="grid gap-1.5 sm:max-w-sm"
                            >
                                <Label for="ga-title"
                                    >Título del correo electrónico</Label
                                >
                                <Input
                                    id="ga-title"
                                    v-model="form.ga_title"
                                    maxlength="100"
                                    :placeholder="campaign.ga_default_title"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Lo verás en Google Analytics como
                                    «utm_campaign».
                                </p>
                                <InputError :message="errors.ga_title" />
                            </div>
                        </div>
                    </template>
                </SummarySection>
            </div>

            <aside class="space-y-6">
                <section
                    v-if="canSend && !isScheduled"
                    class="space-y-3 glass-card p-4"
                    aria-labelledby="s-send"
                >
                    <h2 id="s-send" class="font-semibold">
                        {{ when === 'later' ? 'Programar' : 'Enviar' }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ recipients?.message }}
                        <template v-if="when === 'later' && scheduledAt"
                            >Se enviará el
                            {{ scheduledAt.replace('T', ' a las ') }} ({{
                                timezone
                            }}).</template
                        >
                    </p>
                    <Form
                        v-bind="CampaignController.send.form(campaign.id)"
                        :transform="
                            (d) => ({
                                ...d,
                                scheduled_at:
                                    when === 'later' ? scheduledAt : null,
                            })
                        "
                        class="space-y-3"
                        v-slot="{ errors: sendErrors, processing }"
                    >
                        <InputError :message="sendErrors.scheduled_at" />
                        <div class="grid gap-1.5">
                            <Label for="confirmation"
                                >Escribe <strong>ENVIAR</strong> para
                                confirmar</Label
                            >
                            <Input
                                id="confirmation"
                                v-model="confirmation"
                                name="confirmation"
                                autocomplete="off"
                            />
                            <InputError :message="sendErrors.confirmation" />
                        </div>
                        <Button
                            type="submit"
                            class="w-full"
                            :disabled="
                                processing ||
                                blocked ||
                                editing !== null ||
                                (when === 'later' && !scheduledAt) ||
                                confirmation.trim().toUpperCase() !== 'ENVIAR'
                            "
                        >
                            <Spinner v-if="processing" /><CalendarClock
                                v-else-if="when === 'later'"
                                aria-hidden="true"
                            /><Send v-else aria-hidden="true" />
                            {{
                                when === 'later'
                                    ? 'Programar envío'
                                    : 'Enviar ahora'
                            }}
                        </Button>
                        <p v-if="blocked" class="text-sm text-destructive">
                            Corrige los puntos en rojo para poder enviar.
                        </p>
                        <p
                            v-else-if="editing !== null"
                            class="text-sm text-muted-foreground"
                        >
                            Guarda o cancela la sección que estás editando.
                        </p>
                    </Form>
                </section>

                <CampaignApprovalPanel
                    :campaign-id="campaign.id"
                    :approval="approval"
                    :comments="comments"
                    :brevity-score="brevityScore"
                />

                <section class="space-y-2" aria-labelledby="s-checks">
                    <h2 id="s-checks" class="font-semibold">
                        Lista de verificación
                    </h2>
                    <ul class="grid gap-2">
                        <li
                            v-for="c in checks"
                            :key="c.key"
                            class="flex gap-2 text-sm"
                        >
                            <CheckCircle2
                                v-if="c.status === 'ok'"
                                class="mt-0.5 size-4 shrink-0 text-emerald-600"
                                aria-label="Correcto"
                            />
                            <AlertTriangle
                                v-else-if="c.status === 'warning'"
                                class="mt-0.5 size-4 shrink-0 text-amber-600"
                                aria-label="Advertencia"
                            />
                            <XCircle
                                v-else
                                class="mt-0.5 size-4 shrink-0 text-destructive"
                                aria-label="Error"
                            />
                            <span>{{ c.message }}</span>
                        </li>
                    </ul>
                    <Button
                        v-if="!linksChecked"
                        size="sm"
                        variant="outline"
                        :disabled="checkingLinks"
                        @click="checkLinks"
                        ><Spinner v-if="checkingLinks" />Comprobar
                        enlaces</Button
                    >
                </section>

                <section
                    v-if="canManage"
                    class="space-y-2"
                    aria-labelledby="s-test"
                >
                    <h2 id="s-test" class="font-semibold">Enviar una prueba</h2>
                    <Form
                        v-bind="CampaignController.sendTest.form(campaign.id)"
                        :options="{ preserveScroll: true }"
                        class="flex gap-2"
                        v-slot="{ errors: testErrors, processing }"
                    >
                        <div class="grid flex-1 gap-1">
                            <Label for="test-emails" class="sr-only"
                                >Correos de prueba</Label
                            >
                            <Input
                                id="test-emails"
                                name="emails"
                                placeholder="tu@correo.com, otra@correo.com"
                            />
                            <InputError :message="testErrors.emails" />
                        </div>
                        <Button
                            type="submit"
                            variant="secondary"
                            :disabled="processing"
                            ><Spinner v-if="processing" />Probar</Button
                        >
                    </Form>
                    <p class="text-xs text-muted-foreground">
                        Hasta 5 correos. Si alguno es un contacto, se usan sus
                        datos reales.
                    </p>
                </section>
            </aside>
        </div>
    </div>
</template>
