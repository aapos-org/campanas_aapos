<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    Copy,
    Eye,
    Megaphone,
    MoreHorizontal,
    Pencil,
    Plus,
    Trash2,
    Type,
} from '@lucide/vue';
import { ref } from 'vue';
import CampaignController from '@/actions/App/Http/Controllers/Campaigns/CampaignController';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import BrevityScore from '@/components/email/BrevityScore.vue';
import { useFormat } from '@/composables/useFormat';
import { usePermissions } from '@/composables/usePermissions';
import {
    destroy,
    duplicate,
    edit,
    index,
    review,
    show,
} from '@/routes/campaigns';
import type { CampaignSummary, Paginated } from '@/types';

defineProps<{
    campaigns: Paginated<CampaignSummary>;
    historic: boolean;
    historicCount: number;
    toApprove: boolean;
    pendingApprovalCount: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Campañas', href: index() }] },
});

const { dateTime, number } = useFormat();
const { can } = usePermissions();
const creating = ref(false);

// Row actions: rename (any state), replicate as a draft, delete drafts and cancelled ones.
const renaming = ref<CampaignSummary | null>(null);
const deleting = ref<CampaignSummary | null>(null);
const confirmDelete = ref(false);

const deletable = (c: CampaignSummary) =>
    ['draft', 'cancelled'].includes(c.status) && !c.is_historic;
const replicate = (c: CampaignSummary) => router.post(duplicate.url(c.id));
const askDelete = (c: CampaignSummary) => {
    deleting.value = c;
    confirmDelete.value = true;
};
const remove = () =>
    deleting.value &&
    router.delete(destroy.url(deleting.value.id), { preserveScroll: true });

const editable = (c: CampaignSummary) =>
    ['draft', 'scheduled'].includes(c.status) && !c.is_historic;
const link = (c: CampaignSummary) => {
    if (
        editable(c) &&
        c.approval_status === 'pending' &&
        can('campaigns.approve')
    ) {
        return review(c.id);
    }

    return editable(c) && can('campaigns.manage') ? edit(c.id) : show(c.id);
};
const APPROVAL: Record<string, { label: string; class: string }> = {
    pending: {
        label: 'Por aprobar',
        class: 'bg-amber-500/15 text-amber-800 dark:text-amber-200',
    },
    approved: {
        label: 'Aprobada',
        class: 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-200',
    },
    changes_requested: {
        label: 'Cambios pedidos',
        class: 'bg-destructive/15 text-destructive',
    },
};
</script>

<template>
    <Head title="Campañas" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <Heading
                title="Campañas"
                description="Crea, envía y sigue tus campañas de correo."
            />
            <Button
                v-if="can('campaigns.manage')"
                class="w-full sm:w-auto"
                @click="creating = true"
                ><Plus aria-hidden="true" />Nueva campaña</Button
            >
        </div>

        <nav class="flex gap-2" aria-label="Tipo de campañas">
            <Button
                as-child
                size="sm"
                :variant="historic || toApprove ? 'ghost' : 'secondary'"
                ><Link :href="index()">Campañas</Link></Button
            >
            <Button
                v-if="pendingApprovalCount > 0 || toApprove"
                as-child
                size="sm"
                :variant="toApprove ? 'secondary' : 'ghost'"
                ><Link :href="index({ query: { aprobacion: 1 } })"
                    >Por aprobar ({{ number(pendingApprovalCount) }})</Link
                ></Button
            >
            <Button
                v-if="historicCount > 0"
                as-child
                size="sm"
                :variant="historic ? 'secondary' : 'ghost'"
            >
                <Link :href="index({ query: { historico: 1 } })"
                    >Historial de Mailchimp ({{ number(historicCount) }})</Link
                >
            </Button>
        </nav>

        <EmptyState
            v-if="campaigns.data.length === 0"
            :icon="Megaphone"
            title="Aún no hay campañas"
            description="Crea una, elige la audiencia, diseña el contenido y envíala."
        />

        <ul v-else class="grid gap-2">
            <li
                v-for="c in campaigns.data"
                :key="c.id"
                class="flex items-stretch gap-1 glass-card hover:bg-muted/40"
            >
                <Link
                    :href="link(c)"
                    class="flex min-w-0 flex-1 flex-col gap-2 p-4 sm:flex-row sm:items-center sm:gap-4"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ c.name }}</p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ c.subject ?? 'Sin asunto' }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{
                                ['draft', 'scheduled'].includes(c.status)
                                    ? 'Para'
                                    : 'Enviada a'
                            }}:
                            {{ c.audience ?? 'Sin audiencia' }}
                        </p>
                    </div>
                    <p class="text-sm text-muted-foreground tabular-nums">
                        <template v-if="c.status === 'scheduled'"
                            >Programada:
                            {{ dateTime(c.scheduled_at) }}</template
                        >
                        <template v-else-if="c.recipients_count"
                            >{{ number(c.sent_count) }} /
                            {{ number(c.recipients_count) }} enviados</template
                        >
                        <template v-else>{{
                            dateTime(c.finished_at ?? c.updated_at)
                        }}</template>
                    </p>
                    <BrevityScore
                        v-if="c.brevity_score !== null && editable(c)"
                        compact
                        :score="c.brevity_score"
                    />
                    <span
                        v-if="c.approval_status && editable(c)"
                        class="rounded-full px-2 py-0.5 text-xs"
                        :class="APPROVAL[c.approval_status].class"
                        >{{ APPROVAL[c.approval_status].label }}</span
                    >
                    <CampaignStatusBadge
                        :status="c.status"
                        :label="c.status_label"
                    />
                </Link>
                <DropdownMenu v-if="can('campaigns.manage')">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="my-auto mr-2 shrink-0"
                            :aria-label="`Acciones de «${c.name}»`"
                        >
                            <MoreHorizontal aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-52">
                        <DropdownMenuItem as-child>
                            <Link :href="link(c)">
                                <component
                                    :is="editable(c) ? Pencil : Eye"
                                    aria-hidden="true"
                                />{{ editable(c) ? 'Editar' : 'Ver' }}
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem @select="renaming = c">
                            <Type aria-hidden="true" />Cambiar nombre
                        </DropdownMenuItem>
                        <DropdownMenuItem @select="replicate(c)">
                            <Copy aria-hidden="true" />Replicar
                        </DropdownMenuItem>
                        <template v-if="deletable(c)">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                class="text-destructive focus:text-destructive"
                                @select="askDelete(c)"
                            >
                                <Trash2 aria-hidden="true" />Eliminar
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </li>
        </ul>

        <Pagination :page="campaigns" />
    </div>

    <Dialog v-model:open="creating">
        <DialogContent class="sm:max-w-md">
            <DialogHeader
                ><DialogTitle>Nueva campaña</DialogTitle></DialogHeader
            >
            <Form
                v-bind="CampaignController.store.form()"
                class="space-y-4"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-1.5">
                    <Label for="c-name">Nombre interno</Label>
                    <Input
                        id="c-name"
                        name="name"
                        placeholder="Ej.: Boletín diciembre"
                        required
                        v-focus
                    />
                    <InputError :message="errors.name" />
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="creating = false"
                        >Cancelar</Button
                    >
                    <Button type="submit" :disabled="processing"
                        ><Spinner v-if="processing" />Crear</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="renaming !== null"
        @update:open="(v) => !v && (renaming = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader
                ><DialogTitle>Cambiar nombre</DialogTitle></DialogHeader
            >
            <Form
                v-if="renaming"
                v-bind="CampaignController.rename.form(renaming.id)"
                :options="{ preserveScroll: true }"
                class="space-y-4"
                v-slot="{ errors, processing }"
                @success="renaming = null"
            >
                <div class="grid gap-1.5">
                    <Label for="rename-name">Nombre interno</Label>
                    <Input
                        id="rename-name"
                        name="name"
                        :default-value="renaming.name"
                        maxlength="150"
                        required
                        v-focus
                    />
                    <p class="text-xs text-muted-foreground">
                        Solo lo ve tu equipo; los destinatarios ven el asunto.
                    </p>
                    <InputError :message="errors.name" />
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="renaming = null"
                        >Cancelar</Button
                    >
                    <Button type="submit" :disabled="processing"
                        ><Spinner v-if="processing" />Guardar</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        v-model:open="confirmDelete"
        :title="`¿Eliminar «${deleting?.name ?? ''}»?`"
        description="Se elimina la campaña y su contenido. Esta acción no se puede deshacer desde la aplicación."
        confirm-label="Eliminar"
        destructive
        @confirm="remove"
    />
</template>
