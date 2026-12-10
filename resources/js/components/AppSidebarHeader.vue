<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useBackNavigation } from '@/composables/useBackNavigation';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const { previousUrl } = useBackNavigation();

const pathOf = (url: string) => new URL(url, window.location.origin).pathname;

/**
 * «Regresar»: the previous page visited in this tab or, when there is none (a link opened
 * directly), the parent in the breadcrumbs, or the dashboard. Hidden on the dashboard itself.
 */
const backUrl = computed<string | null>(() => {
    const current = pathOf(page.url);

    if (previousUrl.value) {
        return previousUrl.value;
    }

    const parent = [...props.breadcrumbs]
        .reverse()
        .map((b) => toUrl(b.href))
        .find((href) => href && pathOf(href) !== current);
    const home = dashboard.url();

    return parent ?? (current === pathOf(home) ? null : home);
});
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-border px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <Button
                v-if="backUrl"
                as-child
                variant="ghost"
                size="sm"
                class="text-muted-foreground"
            >
                <Link :href="backUrl" title="Volver a la página anterior">
                    <ArrowLeft aria-hidden="true" />
                    Regresar
                </Link>
            </Button>
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
    </header>
</template>
