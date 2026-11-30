export type ReviewSeverity = 'info' | 'warning' | 'error';

export type ReviewFinding = {
    severity: ReviewSeverity;
    category: string;
    excerpt: string;
    message: string;
    suggestion: string;
    source: 'local' | 'ai';
};

export type ReviewMetrics = {
    words: number;
    max_words: number;
    subject_chars: number;
    subject_max_chars: number;
    subject_words: number;
    sentences: number;
    avg_sentence_words: number;
    sentence_max_words: number;
    long_paragraphs: number;
    has_bullets: boolean;
    has_bold: boolean;
    has_preheader: boolean;
    score: number;
    score_breakdown: ScorePart[];
};

export type ScorePart = { key: string; points: number; max: number };

/** Public assistant settings for the editor (no secrets). */
export type AssistantConfig = {
    ai_available: boolean;
    live_review_enabled: boolean;
    manual_review_enabled: boolean;
    drafting_available: boolean;
    smart_brevity_enabled: boolean;
    smart_brevity_max_words: number;
    debounce_ms: number;
    min_chars_change: number;
    can_configure: boolean;
};

export type ReviewResponse = {
    available: boolean;
    reason: string | null;
    limited: boolean;
    deterministic: ReviewFinding[];
    ai: ReviewFinding[];
    metrics: ReviewMetrics;
    cached: boolean;
    truncated: boolean;
    usage: {
        day: number;
        month: number;
        daily_limit: number | null;
        monthly_limit: number | null;
    };
    config: AssistantConfig;
};

export type DraftSection = { label: string; text: string; bullets: string[] };

export type Draft = {
    subjects: string[];
    preheader: string;
    greeting: string;
    lede: string;
    why_it_matters: string;
    sections: DraftSection[];
    cta_text: string;
    closing: string;
    editor_notes: string[];
};

export type DraftResponse = {
    available: boolean;
    reason: string | null;
    limited: boolean;
    draft: Draft | null;
    html: string | null;
    mjml: string | null;
    usage: ReviewResponse['usage'];
};
