<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { queues } from '@/routes/admin';

/**
 * Horizon (Laravel's queue dashboard) inside the app layout, so the menu stays at hand.
 */
defineProps<{ horizonUrl: string }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Colas (Horizon)', href: queues() }] },
});
</script>

<template>
    <Head title="Colas (Horizon)" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Colas (Horizon)</h1>
                <p class="text-sm text-muted-foreground">
                    Estado de los trabajos en segundo plano: envíos,
                    importaciones, webhooks y avisos.
                </p>
            </div>
            <Button as-child variant="outline" size="sm"
                ><a :href="horizonUrl" target="_blank" rel="noopener"
                    ><ExternalLink aria-hidden="true" />Abrir en otra pestaña</a
                ></Button
            >
        </div>
        <iframe
            :src="horizonUrl"
            title="Panel de colas de Horizon"
            class="min-h-[640px] w-full flex-1 overflow-hidden glass-card rounded-xl border"
        />
    </div>
</template>
