<script setup lang="ts">
/**
 * Visual email editor: GrapesJS + MJML (responsive emails that work in Outlook).
 * MJML is compiled to HTML in the browser (mjml-browser); the server sanitizes the HTML.
 * Loaded lazily: the editor bundle is only downloaded on the pages that use it.
 */
import type { Editor } from 'grapesjs';
import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { xsrfToken } from '@/lib/http';
import { store as uploadImage } from '@/routes/email-images';

const props = defineProps<{
    mjml: string | null;
    design: Record<string, unknown> | null;
}>();

const emit = defineEmits<{ ready: []; change: [] }>();

const container = ref<HTMLElement | null>(null);
const editor = shallowRef<Editor | null>(null);
const loading = ref(true);
const error = ref<string | null>(null);
const uploadError = ref<string | null>(null);

onMounted(async () => {
    try {
        const [
            { default: grapesjs },
            { default: mjmlPlugin },
            { default: esCore },
            { default: esMjml },
        ] = await Promise.all([
            import('grapesjs'),
            import('grapesjs-mjml'),
            import('grapesjs/locale/es'),
            import('grapesjs-mjml/locale/es'),
            import('grapesjs/dist/css/grapes.min.css'),
            // Icons of the editor panels, bundled locally (GrapesJS would load them from a CDN).
            import('font-awesome/css/font-awesome.min.css'),
        ]);

        editor.value = grapesjs.init({
            container: container.value!,
            height: '100%',
            fromElement: false,
            storageManager: false,
            cssIcons: '',
            selectorManager: { componentFirst: true },
            // Images are uploaded and linked, never embedded in base64: Gmail does not show
            // embedded images and clips messages over ~102 KB.
            assetManager: {
                upload: uploadImage.url(),
                uploadName: 'files',
                embedAsBase64: false,
                credentials: 'same-origin',
                fetchOptions: (options) => ({
                    ...options,
                    headers: {
                        ...(options.headers as Record<string, string>),
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                }),
            },
            i18n: {
                locale: 'es',
                detectLocale: false,
                messages: { es: esCore },
            },
            plugins: [mjmlPlugin],
            pluginsOpts: {
                [mjmlPlugin as unknown as string]: {
                    i18n: { es: esMjml },
                    imagePlaceholderSrc:
                        'https://placehold.co/600x300/e2e8f0/475569?text=Imagen',
                },
            },
        });

        if (props.design && Object.keys(props.design).length > 0) {
            editor.value.loadProjectData(props.design);
        } else {
            editor.value.setComponents(
                props.mjml ??
                    '<mjml><mj-body><mj-section><mj-column><mj-text>Hola {{ nombre | "amigo" }}</mj-text></mj-column></mj-section></mj-body></mjml>',
            );
        }

        editor.value.on('update', () => emit('change'));
        editor.value.on('asset:upload:start', () => (uploadError.value = null));
        editor.value.on('asset:upload:error', () => {
            uploadError.value =
                'No se pudo subir la imagen. Usa PNG, JPG, GIF o WebP de hasta 10 MB.';
        });
        emit('ready');
    } catch (e) {
        error.value = 'No se pudo cargar el editor visual. Recarga la página.';
        console.error(e);
    } finally {
        loading.value = false;
    }
});

onBeforeUnmount(() => editor.value?.destroy());

/**
 * @returns MJML source, compiled HTML and the GrapesJS project (to reopen it later).
 */
const getContent = (): {
    mjml: string;
    html: string;
    design: Record<string, unknown>;
} | null => {
    if (!editor.value) {
        return null;
    }

    const compiled = editor.value.runCommand('mjml-code-to-html') as
        | { html?: string }
        | string
        | undefined;
    const html =
        typeof compiled === 'string' ? compiled : (compiled?.html ?? '');

    return {
        mjml: editor.value.getHtml(),
        html,
        design: editor.value.getProjectData() as Record<string, unknown>,
    };
};

/**
 * Inserts MJML sections (e.g. an AI draft): after the section that holds the selected
 * block or, with nothing selected, before the last section (usually the footer).
 */
const insertMjml = (fragment: string): boolean => {
    const body = editor.value?.getWrapper()?.findType('mj-body')[0];

    if (!editor.value || !body) {
        return false;
    }

    const sections = body.components();
    let at = Math.max(0, sections.length - 1);
    let node = editor.value.getSelected();

    while (node && node.parent() && node.parent() !== body) {
        node = node.parent();
    }

    if (node && node.parent() === body) {
        at = sections.indexOf(node) + 1;
    }

    const added = sections.add(fragment, { at });
    const first = Array.isArray(added) ? added[0] : added;

    if (first) {
        editor.value.select(first);
    }

    return true;
};

defineExpose({ getContent, insertMjml });
</script>

<template>
    <div
        class="relative h-full min-h-[560px] overflow-hidden rounded-lg border bg-white"
    >
        <div
            v-if="loading"
            class="absolute inset-0 z-10 flex items-center justify-center gap-2 bg-background/80 text-sm"
        >
            <Spinner />
            Cargando el editor…
        </div>
        <p v-if="error" class="p-4 text-sm text-destructive" role="alert">
            {{ error }}
        </p>
        <p
            v-if="uploadError"
            class="absolute inset-x-0 top-0 z-20 bg-destructive px-4 py-2 text-sm text-white"
            role="alert"
        >
            {{ uploadError }}
        </p>
        <div ref="container" class="h-full" />
    </div>
</template>
