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

// Icons MJML does not bring are served by the app (public/images/social); the renderer makes
// the path absolute when sending.
const social = (
    name: string,
    href: string,
    label: string,
    extra = '',
): string =>
    `<mj-social-element name="${name}" href="${href}"${extra}>${label}</mj-social-element>`;
const own = (name: string, color: string) =>
    ` src="/images/social/${name}.png" background-color="${color}"`;
const SOCIAL = `<mj-social font-size="13px" icon-size="28px" border-radius="14px" mode="horizontal" align="center">
${social('facebook', 'https://www.facebook.com/', 'Facebook')}
${social('instagram', 'https://www.instagram.com/', 'Instagram')}
${social('x', 'https://x.com/', 'X')}
${social('youtube', 'https://www.youtube.com/', 'YouTube')}
${social('tiktok', 'https://www.tiktok.com/', 'TikTok', own('tiktok', '#000000'))}
${social('whatsapp', 'https://wa.me/', 'WhatsApp', own('whatsapp', '#25D366'))}
${social('linkedin', 'https://www.linkedin.com/', 'LinkedIn')}
${social('email', 'mailto:', 'Correo', own('email', '#6b7280'))}
${social('web', 'https://', 'Sitio web')}
</mj-social>`;

// Friendlier names and categories for the MJML plugin blocks.
const BLOCKS: Record<
    string,
    { label: string; category: string; content?: string }
> = {
    'mj-1-column': { label: '1 columna', category: 'Estructura' },
    'mj-2-columns': { label: '2 columnas', category: 'Estructura' },
    'mj-3-columns': { label: '3 columnas', category: 'Estructura' },
    'mj-wrapper': { label: 'Bloque con fondo', category: 'Estructura' },
    'mj-hero': { label: 'Portada con imagen', category: 'Estructura' },
    'mj-text': { label: 'Texto', category: 'Contenido' },
    'mj-image': { label: 'Imagen', category: 'Contenido' },
    'mj-button': { label: 'Botón', category: 'Contenido' },
    'mj-divider': { label: 'Línea divisoria', category: 'Contenido' },
    'mj-spacer': { label: 'Espacio', category: 'Contenido' },
    'mj-social-group': {
        label: 'Redes sociales',
        category: 'Redes y pie',
        content: `<mj-section><mj-column>${SOCIAL}</mj-column></mj-section>`,
    },
    'mj-social-element': { label: 'Una red social', category: 'Redes y pie' },
    'mj-raw': { label: 'Código HTML', category: 'Avanzado' },
};

const EXTRA_BLOCKS: {
    id: string;
    label: string;
    category: string;
    icon: string;
    content: string;
}[] = [
    {
        id: 'aapos-title',
        label: 'Título',
        category: 'Contenido',
        icon: 'M5 4v3h5.5v12h3V7H19V4z',
        content:
            '<mj-section><mj-column><mj-text font-size="28px" line-height="34px" font-weight="700" color="#0f172a">Escribe aquí el título</mj-text></mj-column></mj-section>',
    },
    {
        id: 'aapos-image-text',
        label: 'Imagen y texto',
        category: 'Contenido',
        icon: 'M3 5h8v8H3zm10 1h8v2h-8zm0 4h8v2h-8zm-10 6h18v2H3z',
        content: `<mj-section><mj-column><mj-image src="https://placehold.co/600x400/e2e8f0/475569?text=Imagen" /></mj-column><mj-column><mj-text font-size="20px" font-weight="700">Título</mj-text><mj-text>Cuenta aquí la historia en dos o tres frases.</mj-text><mj-button align="left" href="https://">Leer más</mj-button></mj-column></mj-section>`,
    },
    {
        id: 'aapos-donate',
        label: 'Botón de donar',
        category: 'Contenido',
        icon: 'M12 21l-1.5-1.3C5.4 15.1 2 12 2 8.3 2 5.3 4.4 3 7.4 3c1.7 0 3.4.8 4.6 2.1C13.2 3.8 14.9 3 16.6 3 19.6 3 22 5.3 22 8.3c0 3.7-3.4 6.8-8.5 11.4z',
        content:
            '<mj-section><mj-column><mj-button background-color="#0f766e" font-size="18px" font-weight="700" inner-padding="14px 32px" border-radius="8px" href="https://">Donar ahora</mj-button></mj-column></mj-section>',
    },
    {
        id: 'aapos-footer',
        label: 'Pie con redes',
        category: 'Redes y pie',
        icon: 'M3 15h18v2H3zm0 4h12v2H3zM6 4h2v2H6zm5 0h2v2h-2zm5 0h2v2h-2z',
        content: `<mj-section background-color="#f1f5f9"><mj-column>${SOCIAL}<mj-text align="center" font-size="12px" color="#64748b">{{ nombre_organizacion }} · {{ direccion_fisica }}<br/><a href="{{ enlace_baja }}" style="color:#64748b">Darme de baja</a> · <a href="{{ preferencias }}" style="color:#64748b">Preferencias</a></mj-text></mj-column></mj-section>`,
    },
];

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
                    blocks: Object.keys(BLOCKS),
                    block: (id: string) => BLOCKS[id] ?? {},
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

        const svg = (d: string) =>
            `<svg viewBox="0 0 24 24"><path fill="currentColor" d="${d}"/></svg>`;
        EXTRA_BLOCKS.forEach((b) =>
            editor.value!.Blocks.add(b.id, {
                label: b.label,
                category: b.category,
                media: svg(b.icon),
                content: b.content,
            }),
        );

        // Blocks open first; selecting something opens its style (colors, sizes, spacing).
        const view = (id: string) =>
            editor.value?.Panels.getButton('views', id)?.set('active', true);
        editor.value.on('load', () => view('open-blocks'));
        editor.value.on('component:selected', () => view('open-sm'));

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

<style>
/* Lighter, wider panels (GrapesJS theme variables). */
.gjs-editor {
    --gjs-primary-color: #ffffff;
    --gjs-secondary-color: #334155;
    --gjs-tertiary-color: #0f766e;
    --gjs-quaternary-color: #0f766e;
    --gjs-main-font: inherit;
    --gjs-font-size: 0.8rem;
}
.gjs-cv-canvas {
    width: 74%;
}
.gjs-pn-views-container,
.gjs-pn-views {
    width: 26%;
}
.gjs-pn-panel,
.gjs-pn-views-container {
    border-color: #e2e8f0;
}
.gjs-block {
    width: calc(50% - 10px);
    min-height: 82px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    box-shadow: none;
}
.gjs-block:hover {
    border-color: #0f766e;
    color: #0f766e;
}
.gjs-block svg {
    width: 34px;
    height: 34px;
}
.gjs-block-category .gjs-title {
    background: #f8fafc;
    font-weight: 600;
}
</style>
