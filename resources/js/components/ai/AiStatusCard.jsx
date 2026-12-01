import { PlugZap } from 'lucide-react';
import { useState } from 'react';
import { useApi } from '../../hooks/useApi';
import { aiService } from '../../services/aiService';
import { Button } from '../common/Button';
import { Card, CardHeader } from '../common/Card';
import { InfoCallout } from '../common/InfoCallout';
import { AsyncContent } from '../common/States';
import { useToast } from '../common/Toast';

/**
 * Provider status (never shows credentials) with a connection test.
 */
export function AiStatusCard() {
    const toast = useToast();
    const state = useApi((signal) => aiService.status(signal), []);
    const [testing, setTesting] = useState(false);

    const test = async () => {
        setTesting(true);

        try {
            const response = await aiService.testConnection();
            toast.success(`${response.message} (${response.data.model}, ${response.data.latency_ms} ms)`);
        } catch (error) {
            toast.error(error.message, { title: 'Connection test failed' });
        } finally {
            setTesting(false);
        }
    };

    return (
        <Card>
            <CardHeader
                title="AI provider"
                icon={PlugZap}
                actions={
                    <Button variant="secondary" size="sm" onClick={test} loading={testing} disabled={!state.data?.ready}>
                        Test connection
                    </Button>
                }
            />
            <AsyncContent state={state}>
                {(status) => (
                    <div className="flex flex-col gap-3 px-5 py-4 text-sm">
                        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div>
                                <dt className="text-xs text-slate-500">Provider</dt>
                                <dd className="font-medium text-slate-900">{status.provider_label}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Model</dt>
                                <dd className="font-mono text-xs font-medium text-slate-900">{status.model}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">API key</dt>
                                <dd className="font-medium text-slate-900">{status.configured ? 'Configured' : 'Missing'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Status</dt>
                                <dd className={`font-medium ${status.ready ? 'text-emerald-700' : 'text-amber-700'}`}>{status.ready ? 'Ready' : status.status === 'disabled' ? 'Disabled' : 'Not configured'}</dd>
                            </div>
                        </dl>
                        {status.fallback_models?.length ? (
                            <p className="text-xs text-slate-500">
                                If <span className="font-mono">{status.model}</span> is overloaded, rate-limited or slow, the app tries <span className="font-mono">{status.fallback_models.join(', then ')}</span>.
                            </p>
                        ) : null}
                        <InfoCallout tone={status.ready ? 'safe' : 'warning'}>
                            {status.message}
                            {!status.configured ? (
                                <span className="mt-1 block text-xs">
                                    In the backend <code>.env</code>: <code>GEMINI_API_KEY=your-key</code> (and optionally <code>GEMINI_MODEL</code>), then run <code>php artisan config:clear</code>. The key is never sent to the browser.
                                </span>
                            ) : null}
                        </InfoCallout>
                    </div>
                )}
            </AsyncContent>
        </Card>
    );
}
