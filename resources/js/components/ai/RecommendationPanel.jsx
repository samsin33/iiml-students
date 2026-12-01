import { AlertTriangle, Bot, ChevronDown, Clock, RefreshCw, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { useApi } from '../../hooks/useApi';
import { aiService } from '../../services/aiService';
import { formatDateTime } from '../../utils/format';
import { SourceBadge } from '../common/Badges';
import { Button } from '../common/Button';
import { InfoCallout } from '../common/InfoCallout';
import { AsyncContent, EmptyState } from '../common/States';
import { useToast } from '../common/Toast';
import { AiDisclaimer } from './AiDisclaimer';

const FAILURE_TITLES = {
    ai_unavailable: 'Gemini is temporarily unavailable',
    ai_rate_limited: 'Gemini rate limit reached',
    ai_invalid_response: 'Gemini’s answer failed validation',
    ai_request_rejected: 'Gemini rejected the request',
    ai_not_configured: 'Gemini is not configured',
    ai_disabled: 'AI is switched off',
};

/**
 * Generic AI panel: shows the latest saved output, generates new Gemini output on request, and offers the
 * clearly labelled rule-based fallback when Gemini is unavailable. Analytics never depend on this panel.
 */
export function RecommendationPanel({ loadLatest, generate, fallback, renderContent, deps = [], subject = 'recommendations' }) {
    const toast = useToast();
    const latest = useApi((signal) => loadLatest(signal), deps);
    const status = useApi((signal) => aiService.status(signal), []);
    const [busy, setBusy] = useState(null);
    const [failure, setFailure] = useState(null);
    const [showNotes, setShowNotes] = useState(false);

    const run = async (kind) => {
        setBusy(kind);
        setFailure(null);

        try {
            const response = await (kind === 'gemini' ? generate() : fallback());
            latest.setData(response);
            toast.success(kind === 'gemini' ? `Gemini ${subject} generated and validated.` : `Rule-based fallback ${subject} generated (not Gemini output).`);
        } catch (error) {
            setFailure(error);
            toast.error(error.message, { title: kind === 'gemini' ? (FAILURE_TITLES[error.code] ?? 'Gemini request failed') : 'Fallback failed' });
        } finally {
            setBusy(null);
        }
    };

    const ready = status.data?.ready;
    const recommendation = latest.data?.data ?? null;
    const stale = latest.data?.meta?.is_stale;

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="text-sm text-slate-600">
                    {status.data ? (
                        ready ? (
                            <span className="inline-flex items-center gap-1.5">
                                <Sparkles className="size-4 text-indigo-500" aria-hidden="true" />
                                Gemini is configured (model <code className="text-xs">{status.data.model}</code>). Generation takes a few seconds.
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1.5 text-amber-800">
                                <AlertTriangle className="size-4" aria-hidden="true" />
                                {status.data.message}{' '}
                                <Link to="/settings" className="font-medium text-indigo-600 hover:text-indigo-500">
                                    Settings
                                </Link>
                            </span>
                        )
                    ) : null}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button icon={Sparkles} onClick={() => run('gemini')} loading={busy === 'gemini'} disabled={busy !== null || !ready} title={ready ? undefined : 'Gemini is not available'}>
                        {recommendation ? 'Regenerate with Gemini' : 'Generate with Gemini'}
                    </Button>
                    <Button variant="secondary" icon={Bot} onClick={() => run('fallback')} loading={busy === 'fallback'} disabled={busy !== null}>
                        Rule-based fallback
                    </Button>
                </div>
            </div>

            {busy === 'gemini' ? (
                <InfoCallout tone="info" title="Generating with Gemini…">
                    The anonymised analytics summary has been sent. The response will be validated against the database before it is shown. This usually takes 15–50 seconds.
                </InfoCallout>
            ) : null}

            {failure ? (
                <InfoCallout tone="warning" title={FAILURE_TITLES[failure.code] ?? 'The AI request failed'}>
                    <p>{failure.message}</p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {failure.retryable !== false ? (
                            <Button size="sm" variant="secondary" icon={RefreshCw} onClick={() => run('gemini')} disabled={busy !== null || !ready}>
                                Retry
                            </Button>
                        ) : null}
                        <Button size="sm" variant="secondary" icon={Bot} onClick={() => run('fallback')} disabled={busy !== null}>
                            Use the rule-based fallback
                        </Button>
                    </div>
                    <p className="mt-2 text-xs">All analytics remain available; only the AI suggestions are affected.</p>
                </InfoCallout>
            ) : null}

            <AsyncContent state={latest} loadingLabel={`Loading saved ${subject}…`}>
                {() =>
                    recommendation === null ? (
                        <EmptyState
                            compact
                            icon={Sparkles}
                            title={`No ${subject} yet`}
                            description={`Generate ${subject} with Gemini, or use the rule-based fallback if AI is unavailable. Both are suggestions for teacher review.`}
                        />
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                <SourceBadge source={recommendation.source} />
                                {recommendation.model ? <span>Model: {recommendation.model}</span> : null}
                                <span className="inline-flex items-center gap-1">
                                    <Clock className="size-3.5" aria-hidden="true" />
                                    {formatDateTime(recommendation.generated_at)}
                                </span>
                                {stale ? (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 font-medium text-amber-800 ring-1 ring-amber-200">
                                        <AlertTriangle className="size-3" aria-hidden="true" />
                                        Data changed since generation; consider regenerating
                                    </span>
                                ) : null}
                            </div>
                            <AiDisclaimer recommendation={recommendation} />
                            {recommendation.validation_notes?.length ? (
                                <div className="rounded-lg ring-1 ring-slate-200">
                                    <button type="button" onClick={() => setShowNotes((value) => !value)} className="flex w-full items-center justify-between px-3 py-2 text-xs font-medium text-slate-600" aria-expanded={showNotes}>
                                        {recommendation.validation_notes.length} validation correction(s) applied to the AI output
                                        <ChevronDown className={`size-4 transition-transform ${showNotes ? 'rotate-180' : ''}`} aria-hidden="true" />
                                    </button>
                                    {showNotes ? (
                                        <ul className="list-disc space-y-1 border-t border-slate-100 px-3 py-2 pl-7 text-xs text-slate-600">
                                            {recommendation.validation_notes.map((note, index) => (
                                                <li key={index}>{note}</li>
                                            ))}
                                        </ul>
                                    ) : null}
                                </div>
                            ) : null}
                            {renderContent(recommendation.content)}
                        </div>
                    )
                }
            </AsyncContent>
        </div>
    );
}
