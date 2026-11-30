<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, ChevronLeft, ChevronRight, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import BrevityScore from '@/components/email/BrevityScore.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    index as calendarIndex,
    store as calendarStore,
} from '@/routes/calendar';
import { content, edit, plan, show } from '@/routes/campaigns';

type Kind = 'sent' | 'sending' | 'scheduled' | 'planned' | 'stopped';
type Item = {
    id: number;
    name: string;
    subject: string | null;
    status: string;
    status_label: string;
    kind: Kind;
    date: string | null;
    time: string | null;
    is_historic: boolean;
    brevity_score: number | null;
    audience: string | null;
    author: string | null;
    recipients_count: number | null;
};
type Unplanned = {
    id: number;
    name: string;
    subject: string | null;
    brevity_score: number | null;
};

const props = defineProps<{
    month: string;
    from: string;
    to: string;
    today: string;
    timezone: string;
    showHistoric: boolean;
    items: Item[];
    unplanned: Unplanned[];
    canPlan: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Calendario', href: calendarIndex() }] },
});

const KINDS: Record<Kind, { label: string; chip: string; dot: string }> = {
    sent: {
        label: 'Enviada',
        chip: 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-200',
        dot: 'bg-emerald-500',
    },
    sending: {
        label: 'En curso',
        chip: 'bg-sky-500/15 text-sky-800 dark:text-sky-200',
        dot: 'bg-sky-500',
    },
    scheduled: {
        label: 'Programada',
        chip: 'bg-primary/20 text-primary',
        dot: 'bg-primary',
    },
    planned: {
        label: 'Prevista (borrador)',
        chip: 'border border-dashed border-amber-500/60 bg-amber-500/10 text-amber-900 dark:text-amber-100',
        dot: 'bg-amber-500',
    },
    stopped: {
        label: 'Cancelada o fallida',
        chip: 'bg-muted text-muted-foreground line-through',
        dot: 'bg-muted-foreground',
    },
};
const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
const MAX_PER_DAY = 4;

// Day strings (YYYY-MM-DD) handled in UTC so the browser's timezone never shifts them.
const addDays = (day: string, n: number) =>
    new Date(Date.parse(`${day}T00:00:00Z`) + n * 86_400_000)
        .toISOString()
        .slice(0, 10);
const days = computed(() => {
    const list: string[] = [];

    for (let d = props.from; d <= props.to; d = addDays(d, 1)) {
        list.push(d);
    }

    return list;
});
const byDay = computed(() => {
    const map = new Map<string, Item[]>();

    for (const item of props.items) {
        if (item.date) {
            map.set(item.date, [...(map.get(item.date) ?? []), item]);
        }
    }

    return map;
});
const agenda = computed(() =>
    days.value
        .filter((d) => d.startsWith(props.month) && byDay.value.has(d))
        .map((d) => ({ day: d, items: byDay.value.get(d)! })),
);

const monthLabel = computed(() =>
    upperFirst(
        new Intl.DateTimeFormat('es-GT', {
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        }).format(new Date(`${props.month}-01T00:00:00Z`)),
    ),
);
/** Only the first letter in capitals: «Lunes, 30 de noviembre», not «Lunes, 30 De Noviembre». */
const upperFirst = (text: string) =>
    text.charAt(0).toUpperCase() + text.slice(1);
const dayLabel = (day: string, opts: Intl.DateTimeFormatOptions) =>
    upperFirst(
        new Intl.DateTimeFormat('es-GT', { ...opts, timeZone: 'UTC' }).format(
            new Date(`${day}T00:00:00Z`),
        ),
    );
const shiftMonth = (n: number) => {
    const [y, m] = props.month.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + n, 1));

    return d.toISOString().slice(0, 7);
};
const visit = (data: Record<string, string | number | boolean>) =>
    router.get(
        calendarIndex.url(),
        { month: props.month, historic: props.showHistoric ? 1 : 0, ...data },
        { preserveState: true, preserveScroll: true, replace: true },
    );

// Details panel.
const selected = ref<Item | null>(null);
const dayOpen = ref<string | null>(null);
const plannedFor = ref('');
const openItem = (item: Item) => {
    selected.value = item;
    plannedFor.value = item.date ?? '';
};
const movePlan = (id: number, day: string | null) =>
    router.put(
        plan.url(id),
        { planned_for: day },
        {
            preserveScroll: true,
            onSuccess: () => (selected.value = null),
        },
    );

// Drag and drop of drafts (the panel and the date field are the keyboard alternative).
const dragging = ref<number | null>(null);
const over = ref<string | null>(null);
const drop = (day: string) => {
    if (dragging.value !== null) {
        movePlan(dragging.value, day);
    }

    dragging.value = null;
    over.value = null;
};

// Plan a new campaign.
const planning = ref(false);
const form = useForm({ name: '', planned_for: '' });
const openPlan = (day: string) => {
    form.reset();
    form.clearErrors();
    form.planned_for = day;
    planning.value = true;
};
const submitPlan = () =>
    form.post(calendarStore.url(), {
        preserveScroll: true,
        onSuccess: () => (planning.value = false),
    });
</script>

<template>
    <Head title="Calendario editorial" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Calendario editorial</h1>
                <p class="text-sm text-muted-foreground">
                    Lo enviado, lo programado y lo previsto, por día ({{
                        timezone
                    }}).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Mes anterior"
                    @click="visit({ month: shiftMonth(-1) })"
                    ><ChevronLeft aria-hidden="true"
                /></Button>
                <h2 class="min-w-40 text-center font-medium" aria-live="polite">
                    {{ monthLabel }}
                </h2>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Mes siguiente"
                    @click="visit({ month: shiftMonth(1) })"
                    ><ChevronRight aria-hidden="true"
                /></Button>
                <Button
                    variant="secondary"
                    @click="visit({ month: today.slice(0, 7) })"
                    >Hoy</Button
                >
                <Button v-if="canPlan" @click="openPlan(today)"
                    ><Plus aria-hidden="true" />Planificar</Button
                >
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground"
        >
            <span
                v-for="(k, key) in KINDS"
                :key="key"
                class="flex items-center gap-1.5"
                ><span class="size-2 rounded-full" :class="k.dot" />{{
                    k.label
                }}</span
            >
            <label
                class="ml-auto flex items-center gap-2 text-sm text-foreground"
                ><Checkbox
                    :model-value="showHistoric"
                    @update:model-value="
                        (v) => visit({ historic: v === true ? 1 : 0 })
                    "
                />Historial de Mailchimp</label
            >
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_260px]">
            <!-- Month grid (tablet and up) -->
            <div class="hidden overflow-hidden glass-card md:block">
                <div
                    class="grid grid-cols-7 border-b text-center text-xs font-medium text-muted-foreground"
                >
                    <div v-for="w in WEEKDAYS" :key="w" class="py-2">
                        {{ w }}
                    </div>
                </div>
                <div class="grid grid-cols-7">
                    <div
                        v-for="day in days"
                        :key="day"
                        class="group relative min-h-28 border-r border-b p-1.5 last:border-r-0 [&:nth-child(7n)]:border-r-0"
                        :class="[
                            day.startsWith(month) ? '' : 'bg-muted/30',
                            over === day ? 'bg-primary/10' : '',
                        ]"
                        @dragover.prevent="over = day"
                        @dragleave="over === day && (over = null)"
                        @drop.prevent="drop(day)"
                    >
                        <div class="mb-1 flex items-center justify-between">
                            <span
                                class="flex size-6 items-center justify-center rounded-full text-xs tabular-nums"
                                :class="[
                                    day === today
                                        ? 'bg-primary font-semibold text-primary-foreground'
                                        : day.startsWith(month)
                                          ? ''
                                          : 'text-muted-foreground',
                                ]"
                                :aria-label="
                                    dayLabel(day, { dateStyle: 'full' })
                                "
                                >{{ Number(day.slice(8)) }}</span
                            >
                            <button
                                v-if="canPlan"
                                type="button"
                                class="rounded p-0.5 text-muted-foreground opacity-0 group-hover:opacity-100 hover:bg-muted focus-visible:opacity-100"
                                :aria-label="`Planificar una campaña el ${dayLabel(day, { dateStyle: 'long' })}`"
                                @click="openPlan(day)"
                            >
                                <Plus class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>
                        <ul class="space-y-1">
                            <li
                                v-for="item in (byDay.get(day) ?? []).slice(
                                    0,
                                    MAX_PER_DAY,
                                )"
                                :key="item.id"
                            >
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-1 truncate rounded px-1.5 py-0.5 text-left text-[11px] leading-4"
                                    :class="[
                                        KINDS[item.kind].chip,
                                        item.is_historic ? 'opacity-70' : '',
                                    ]"
                                    :draggable="
                                        canPlan && item.kind === 'planned'
                                    "
                                    :title="`${item.name} · ${KINDS[item.kind].label}`"
                                    @dragstart="dragging = item.id"
                                    @dragend="dragging = null"
                                    @click="openItem(item)"
                                >
                                    <span
                                        v-if="item.time"
                                        class="shrink-0 tabular-nums opacity-80"
                                        >{{ item.time }}</span
                                    >
                                    <span class="truncate">{{
                                        item.name
                                    }}</span>
                                </button>
                            </li>
                            <li
                                v-if="
                                    (byDay.get(day)?.length ?? 0) > MAX_PER_DAY
                                "
                            >
                                <button
                                    type="button"
                                    class="px-1.5 text-[11px] text-muted-foreground underline-offset-2 hover:underline"
                                    @click="dayOpen = day"
                                >
                                    +{{ byDay.get(day)!.length - MAX_PER_DAY }}
                                    más
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Agenda (phones) -->
            <div class="space-y-3 md:hidden">
                <p
                    v-if="!agenda.length"
                    class="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground"
                >
                    No hay campañas este mes.
                </p>
                <section
                    v-for="group in agenda"
                    :key="group.day"
                    class="glass-card p-3"
                >
                    <h3 class="mb-2 text-sm font-medium">
                        {{
                            dayLabel(group.day, {
                                weekday: 'long',
                                day: 'numeric',
                                month: 'long',
                            })
                        }}
                    </h3>
                    <ul class="space-y-1.5">
                        <li v-for="item in group.items" :key="item.id">
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-sm"
                                :class="KINDS[item.kind].chip"
                                @click="openItem(item)"
                            >
                                <span v-if="item.time" class="tabular-nums">{{
                                    item.time
                                }}</span>
                                <span class="truncate">{{ item.name }}</span>
                            </button>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- Drafts without a date -->
            <aside
                v-if="canPlan"
                class="h-fit space-y-2 glass-card p-3"
                aria-labelledby="unplanned"
            >
                <h2 id="unplanned" class="text-sm font-medium">
                    Borradores sin fecha
                </h2>
                <p class="text-xs text-muted-foreground">
                    Arrástralos a un día, o ábrelos para elegir la fecha.
                </p>
                <p
                    v-if="!unplanned.length"
                    class="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                >
                    Todos los borradores tienen fecha.
                </p>
                <ul class="space-y-1.5">
                    <li v-for="d in unplanned" :key="d.id">
                        <button
                            type="button"
                            draggable="true"
                            class="flex w-full items-center justify-between gap-2 rounded-md border border-dashed px-2 py-1.5 text-left text-sm hover:bg-muted/50"
                            @dragstart="dragging = d.id"
                            @dragend="dragging = null"
                            @click="
                                openItem({
                                    ...d,
                                    status: 'draft',
                                    status_label: 'Borrador',
                                    kind: 'planned',
                                    date: null,
                                    time: null,
                                    is_historic: false,
                                    audience: null,
                                    author: null,
                                    recipients_count: null,
                                })
                            "
                        >
                            <span class="truncate">{{ d.name }}</span>
                            <BrevityScore
                                v-if="d.brevity_score !== null"
                                compact
                                :score="d.brevity_score"
                            />
                        </button>
                    </li>
                </ul>
            </aside>
        </div>
    </div>

    <!-- Day with many campaigns -->
    <Dialog
        :open="dayOpen !== null"
        @update:open="(v) => !v && (dayOpen = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{
                    dayOpen ? dayLabel(dayOpen, { dateStyle: 'full' }) : ''
                }}</DialogTitle>
                <DialogDescription>Campañas de este día.</DialogDescription>
            </DialogHeader>
            <ul class="space-y-1.5">
                <li
                    v-for="item in byDay.get(dayOpen ?? '') ?? []"
                    :key="item.id"
                >
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-sm"
                        :class="KINDS[item.kind].chip"
                        @click="
                            dayOpen = null;
                            openItem(item);
                        "
                    >
                        <span v-if="item.time" class="tabular-nums">{{
                            item.time
                        }}</span>
                        <span class="truncate">{{ item.name }}</span>
                    </button>
                </li>
            </ul>
        </DialogContent>
    </Dialog>

    <!-- Campaign details -->
    <Sheet
        :open="selected !== null"
        @update:open="(v) => !v && (selected = null)"
    >
        <SheetContent v-if="selected" class="w-full gap-0 sm:max-w-md">
            <SheetHeader>
                <SheetTitle>{{ selected.name }}</SheetTitle>
                <SheetDescription class="flex items-center gap-2"
                    ><span
                        class="size-2 rounded-full"
                        :class="KINDS[selected.kind].dot"
                    />{{ selected.status_label
                    }}<template v-if="selected.is_historic">
                        · Historial de Mailchimp</template
                    ></SheetDescription
                >
            </SheetHeader>
            <div class="space-y-4 px-4 pb-4 text-sm">
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5">
                    <template v-if="selected.date">
                        <dt class="text-muted-foreground">
                            {{
                                selected.kind === 'planned'
                                    ? 'Fecha prevista'
                                    : 'Fecha'
                            }}
                        </dt>
                        <dd>
                            {{ dayLabel(selected.date, { dateStyle: 'full' })
                            }}<template v-if="selected.time">
                                · {{ selected.time }}</template
                            >
                        </dd>
                    </template>
                    <dt class="text-muted-foreground">Asunto</dt>
                    <dd>{{ selected.subject || 'Sin asunto' }}</dd>
                    <template v-if="selected.audience">
                        <dt class="text-muted-foreground">Audiencia</dt>
                        <dd>{{ selected.audience }}</dd>
                    </template>
                    <template v-if="selected.author">
                        <dt class="text-muted-foreground">Creada por</dt>
                        <dd>{{ selected.author }}</dd>
                    </template>
                    <template
                        v-if="
                            selected.recipients_count &&
                            selected.kind !== 'planned'
                        "
                    >
                        <dt class="text-muted-foreground">Destinatarios</dt>
                        <dd class="tabular-nums">
                            {{
                                selected.recipients_count.toLocaleString(
                                    'es-GT',
                                )
                            }}
                        </dd>
                    </template>
                </dl>

                <section v-if="selected.brevity_score !== null">
                    <h3
                        class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Smart Brevity
                    </h3>
                    <BrevityScore :score="selected.brevity_score" />
                </section>

                <form
                    v-if="canPlan && selected.kind === 'planned'"
                    class="space-y-2 rounded-lg border p-3"
                    @submit.prevent="movePlan(selected.id, plannedFor || null)"
                >
                    <Label for="planned-for" class="flex items-center gap-1.5"
                        ><CalendarDays class="size-4" aria-hidden="true" />Fecha
                        prevista</Label
                    >
                    <Input id="planned-for" v-model="plannedFor" type="date" />
                    <p class="text-xs text-muted-foreground">
                        Solo organiza el calendario: el envío se programa desde
                        la campaña.
                    </p>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm">Guardar fecha</Button>
                        <Button
                            v-if="selected.date"
                            type="button"
                            size="sm"
                            variant="ghost"
                            @click="movePlan(selected.id, null)"
                            >Quitar fecha</Button
                        >
                    </div>
                </form>

                <div class="flex flex-wrap gap-2">
                    <template v-if="selected.status === 'draft'">
                        <Button as-child size="sm"
                            ><Link :href="edit(selected.id)"
                                >Editar campaña</Link
                            ></Button
                        >
                        <Button as-child size="sm" variant="secondary"
                            ><Link :href="content(selected.id)"
                                >Contenido</Link
                            ></Button
                        >
                    </template>
                    <Button v-else as-child size="sm" variant="secondary"
                        ><Link :href="show(selected.id)"
                            >Ver campaña</Link
                        ></Button
                    >
                </div>
            </div>
        </SheetContent>
    </Sheet>

    <!-- Plan a new campaign -->
    <Dialog v-model:open="planning">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Planificar una campaña</DialogTitle>
                <DialogDescription
                    >Crea un borrador con fecha prevista. El envío se programa
                    después, desde la campaña.</DialogDescription
                >
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submitPlan">
                <div class="grid gap-1.5">
                    <Label for="plan-name">Nombre interno</Label>
                    <Input
                        id="plan-name"
                        v-model="form.name"
                        maxlength="150"
                        required
                        placeholder="Ej.: Boletín de diciembre"
                    />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="plan-date">Fecha prevista</Label>
                    <Input
                        id="plan-date"
                        v-model="form.planned_for"
                        type="date"
                        required
                    />
                    <InputError :message="form.errors.planned_for" />
                </div>
                <DialogFooter>
                    <Button type="submit" :disabled="form.processing"
                        >Planificar</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
