import type { ReviewFinding, ReviewMetrics, ScorePart } from '@/types';

/**
 * Browser mirror of App\Services\Ai\ContentLint: instant deterministic checks and Smart
 * Brevity metrics while typing. The server runs the same checks with the same thresholds
 * on every review, and its answer replaces these.
 */
export const SUBJECT_MAX_CHARS = 50;
export const SENTENCE_MAX_WORDS = 20;
const PARAGRAPH_MAX_WORDS = 60;

const wordCount = (text: string) =>
    (text.match(/[\p{L}\p{N}][\p{L}\p{N}'’-]*/gu) ?? []).length;
const clean = (text: string) => text.replace(/\s+/g, ' ').trim();

/** Visible text of an HTML fragment (no scripts or styles). */
export function textOf(html: string): string {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script, style, head, title').forEach((n) =>
        n.remove(),
    );

    separateBlocks(doc);

    return clean(doc.body?.textContent ?? '');
}

/** Blocks end sentences: «noviembre.</p><p>Por qué» must not read as one word. */
const BLOCKS = 'p, li, div, td, th, tr, h1, h2, h3, h4, h5, h6, br, blockquote';

function separateBlocks(doc: Document): void {
    doc.querySelectorAll(BLOCKS).forEach((el) =>
        el.appendChild(doc.createTextNode(' ')),
    );
}

export function lintContent(
    subject: string,
    preheader: string | null,
    html: string,
    knownTags: string[],
    maxWords: number,
    smartBrevity: boolean,
): { findings: ReviewFinding[]; metrics: ReviewMetrics } {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script, style, head, title').forEach((n) =>
        n.remove(),
    );
    separateBlocks(doc);
    const text = clean(doc.body?.textContent ?? '');
    const findings: ReviewFinding[] = [];
    const add = (
        severity: ReviewFinding['severity'],
        category: string,
        message: string,
        excerpt = '',
        suggestion = '',
    ) =>
        findings.push({
            severity,
            category,
            excerpt,
            message,
            suggestion,
            source: 'local',
        });

    const s = subject.trim();

    if (!s) {
        add('error', 'asunto', 'Falta el asunto.');
    } else {
        const letters = s.replace(/[^\p{L}]/gu, '');

        if (letters.length >= 6 && letters.toUpperCase() === letters) {
            add(
                'warning',
                'spam',
                'El asunto está todo en mayúsculas: los filtros lo marcan como spam.',
                s,
            );
        }

        if (smartBrevity && s.length > SUBJECT_MAX_CHARS) {
            add(
                'info',
                'smart_brevity',
                `El asunto tiene ${s.length} caracteres; Smart Brevity recomienda unos ${SUBJECT_MAX_CHARS}, con la palabra más fuerte primero.`,
                s,
            );
        }
    }

    if (!preheader?.trim()) {
        add(
            'warning',
            'asunto',
            'Falta el texto de vista previa: es lo que se lee junto al asunto en la bandeja de entrada.',
        );
    }

    const known = new Set(knownTags.map((k) => k.toLowerCase()));
    const unknown = new Set<string>();

    for (const m of `${html} ${subject} ${preheader ?? ''}`.matchAll(
        /\{\{\s*([^}|\s]+)\s*(?:\|[^}]*)?\}\}/gu,
    )) {
        if (!known.has(m[1].toLowerCase())) {
            unknown.add(`{{ ${m[1]} }}`);
        }
    }

    unknown.forEach((tag) =>
        add(
            'error',
            'variables',
            `La variable «${tag}» no existe: se enviaría tal cual.`,
            tag,
            'Elige una variable de la lista «Variables de personalización».',
        ),
    );

    doc.querySelectorAll('a').forEach((a) => {
        const href = (a.getAttribute('href') ?? '').trim();

        if (href === '' || href === '#') {
            add(
                'warning',
                'enlaces',
                'Hay un enlace sin dirección.',
                clean(a.textContent ?? ''),
            );
        } else if (href.toLowerCase().startsWith('http://')) {
            add(
                'warning',
                'enlaces',
                'Un enlace usa http:// en lugar de https://.',
                href,
                `https://${href.slice(7)}`,
            );
        }
    });

    const noAlt = [...doc.querySelectorAll('img')].filter(
        (img) => !(img.getAttribute('alt') ?? '').trim(),
    ).length;

    if (noAlt > 0) {
        add(
            'warning',
            'imagenes',
            `${noAlt} ${noAlt === 1 ? 'imagen' : 'imágenes'} sin texto alternativo (alt): quien no ve las imágenes no sabrá qué muestran.`,
        );
    }

    const sentences = text
        .split(/(?<=[.!?¡¿…])\s+/u)
        .filter((x) => wordCount(x) > 0);
    const words = wordCount(text);
    const blocks = [
        ...doc.querySelectorAll('p, li, h1, h2, h3'),
        ...[...doc.querySelectorAll('div, td')].filter(
            (el) => !el.querySelector('div, p, table, td'),
        ),
    ]
        .map((el) => clean(el.textContent ?? ''))
        .filter(Boolean);
    const longParagraphs = [...new Set(blocks)].filter(
        (p) =>
            p.split(/(?<=[.!?])\s+/u).length > 2 ||
            wordCount(p) > PARAGRAPH_MAX_WORDS,
    ).length;

    if (smartBrevity && words > maxWords) {
        add(
            'info',
            'smart_brevity',
            `El correo tiene ${words} palabras; el máximo sugerido es ${maxWords}. Mueve el detalle a un enlace «Ver más».`,
        );
    }

    const base = {
        words,
        max_words: maxWords,
        subject_chars: s.length,
        subject_max_chars: SUBJECT_MAX_CHARS,
        subject_words: wordCount(s),
        sentences: sentences.length,
        avg_sentence_words: sentences.length
            ? Math.round((words / sentences.length) * 10) / 10
            : 0,
        sentence_max_words: SENTENCE_MAX_WORDS,
        long_paragraphs: longParagraphs,
        has_bullets: !!doc.querySelector('ul, ol'),
        has_bold:
            !!doc.querySelector('strong, b') ||
            [...doc.querySelectorAll('[style]')].some((el) =>
                /font-weight:\s*(bold|[6-9]00)/i.test(
                    el.getAttribute('style') ?? '',
                ),
            ),
        has_preheader: !!preheader?.trim(),
    };

    return { findings, metrics: { ...base, ...brevityScore(base) } };
}

/**
 * Smart Brevity score (0–100), mirror of ContentLint::score() (same weights and thresholds).
 */
export function brevityScore(
    m: Omit<ReviewMetrics, 'score' | 'score_breakdown'>,
): Pick<ReviewMetrics, 'score' | 'score_breakdown'> {
    const max = Math.max(1, m.max_words);
    const fall = (value: number, good: number, bad: number, points: number) =>
        Math.round(
            points * Math.max(0, Math.min(1, (bad - value) / (bad - good))),
        );
    const empty = m.words === 0;

    const breakdown: ScorePart[] = [
        {
            key: 'extension',
            max: 25,
            points: empty
                ? 0
                : m.words <= max
                  ? 25
                  : fall(m.words, max, max * 2, 25),
        },
        {
            key: 'asunto',
            max: 15,
            points:
                m.subject_chars === 0
                    ? 0
                    : m.subject_chars <= SUBJECT_MAX_CHARS
                      ? 15
                      : fall(m.subject_chars, SUBJECT_MAX_CHARS, 90, 15),
        },
        {
            key: 'frases',
            max: 20,
            points: empty
                ? 0
                : m.avg_sentence_words <= SENTENCE_MAX_WORDS
                  ? 20
                  : fall(m.avg_sentence_words, SENTENCE_MAX_WORDS, 35, 20),
        },
        {
            key: 'parrafos',
            max: 15,
            points: empty ? 0 : ([15, 8][m.long_paragraphs] ?? 0),
        },
        { key: 'vinetas', max: 10, points: m.has_bullets ? 10 : 0 },
        { key: 'negritas', max: 10, points: m.has_bold ? 10 : 0 },
        { key: 'vista_previa', max: 5, points: m.has_preheader ? 5 : 0 },
    ];

    return {
        score: breakdown.reduce((sum, p) => sum + p.points, 0),
        score_breakdown: breakdown,
    };
}

export const SCORE_PARTS: Record<string, { label: string; tip: string }> = {
    extension: {
        label: 'Extensión',
        tip: 'Hasta el máximo de palabras; el detalle va a un «Ver más».',
    },
    asunto: {
        label: 'Asunto',
        tip: `Unos ${SUBJECT_MAX_CHARS} caracteres, la palabra más fuerte primero.`,
    },
    frases: {
        label: 'Frases cortas',
        tip: `Media de ${SENTENCE_MAX_WORDS} palabras o menos por frase.`,
    },
    parrafos: {
        label: 'Párrafos breves',
        tip: 'Párrafos de 1 o 2 oraciones.',
    },
    vinetas: { label: 'Viñetas', tip: 'Listas para 3 o más elementos.' },
    negritas: {
        label: 'Etiquetas en negrita',
        tip: '«Por qué importa», «Qué sigue»… para escanear.',
    },
    vista_previa: {
        label: 'Texto de vista previa',
        tip: 'Complementa el asunto en la bandeja de entrada.',
    },
};

/** Words for a score, shared by the editor, the calendar and the approval view. */
export function scoreLabel(score: number): {
    label: string;
    tone: 'good' | 'ok' | 'low';
} {
    if (score >= 80) {
        return { label: 'Excelente', tone: 'good' };
    }

    if (score >= 60) {
        return { label: 'Bien', tone: 'ok' };
    }

    return {
        label: score >= 40 ? 'Mejorable' : 'Difícil de escanear',
        tone: 'low',
    };
}
