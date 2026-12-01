import { Bot, ShieldCheck, Sparkles } from 'lucide-react';

/**
 * Always-visible provenance label: Gemini output vs. the rule-based fallback.
 */
export function AiDisclaimer({ recommendation }) {
    const isAi = recommendation.is_ai_generated;

    return (
        <div className={`flex items-start gap-3 rounded-xl p-3 text-xs leading-5 ring-1 ring-inset ${isAi ? 'bg-indigo-50 text-indigo-900 ring-indigo-200' : 'bg-amber-50 text-amber-900 ring-amber-200'}`}>
            {isAi ? <Sparkles className="mt-0.5 size-4 shrink-0 text-indigo-500" aria-hidden="true" /> : <Bot className="mt-0.5 size-4 shrink-0 text-amber-600" aria-hidden="true" />}
            <div>
                <p className="font-semibold">{recommendation.source_label}</p>
                <p>{recommendation.disclaimer}</p>
                {isAi ? (
                    <p className="mt-1 flex items-center gap-1 text-indigo-700">
                        <ShieldCheck className="size-3.5" aria-hidden="true" />
                        Validated against the database before display: unknown subjects removed, figures checked, clinical language rejected.
                    </p>
                ) : null}
            </div>
        </div>
    );
}
