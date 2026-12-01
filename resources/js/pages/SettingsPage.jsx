import { Building2, Gauge, RotateCcw, Save, Scale, ShieldAlert, SlidersHorizontal, Sparkles, Target } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { AiStatusCard } from '../components/ai/AiStatusCard';
import { Button } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { TextField, Toggle } from '../components/common/Fields';
import { InfoCallout } from '../components/common/InfoCallout';
import { ConfirmDialog } from '../components/common/Modal';
import { PageHeader } from '../components/common/PageHeader';
import { AsyncContent } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { settingsService } from '../services/settingsService';

const COMPONENTS = [
    ['academic', 'Academic performance', 'Shortfall of the overall average below the academic benchmark. Always enabled.'],
    ['attendance', 'Attendance', 'Shortfall of attendance below the attendance threshold.'],
    ['assignment', 'Assignment completion', 'Shortfall of assignment completion below its threshold.'],
];

function toNumber(value) {
    const number = Number(value);

    return Number.isFinite(number) ? number : 0;
}

function BandPreview({ bands }) {
    return (
        <ul className="flex flex-wrap gap-2 text-xs">
            {bands.map(([label, from, to, classes]) => (
                <li key={label} className={`rounded-full px-2.5 py-1 font-medium ring-1 ring-inset ${classes}`}>
                    {label}: {from}–{to}
                </li>
            ))}
        </ul>
    );
}

function SettingsForm({ initial, onSaved }) {
    const toast = useToast();
    const { refresh } = useLookups();
    const [form, setForm] = useState(initial.settings);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const [resetOpen, setResetOpen] = useState(false);
    const [resetting, setResetting] = useState(false);

    useEffect(() => setForm(initial.settings), [initial]);

    const dirty = JSON.stringify(form) !== JSON.stringify(initial.settings);
    const error = (key) => errors[key]?.[0];
    const set = (key, value) => setForm((current) => ({ ...current, [key]: value }));
    const setNested = (group, key, value) => setForm((current) => ({ ...current, [group]: { ...current[group], [key]: value } }));
    const setComponent = (component, key, value) =>
        setForm((current) => ({ ...current, risk_components: { ...current.risk_components, [component]: { ...current.risk_components[component], [key]: value } } }));

    const weightTotal = useMemo(
        () => Object.values(form.risk_components).reduce((sum, component) => sum + (component.enabled ? toNumber(component.weight) : 0), 0),
        [form.risk_components],
    );

    const save = async () => {
        setSaving(true);
        setErrors({});

        try {
            const response = await settingsService.update(form);
            toast.success(response.message);
            refresh();
            onSaved(response.data);
        } catch (caught) {
            setErrors(caught.errors ?? {});
            toast.error(caught.status === 422 ? 'Please correct the highlighted settings.' : caught.message, { title: 'Settings not saved' });
        } finally {
            setSaving(false);
        }
    };

    const reset = async () => {
        setResetting(true);

        try {
            const response = await settingsService.reset();
            toast.success(response.message);
            refresh();
            setErrors({});
            onSaved(response.data);
            setResetOpen(false);
        } catch (caught) {
            toast.error(caught.message);
        } finally {
            setResetting(false);
        }
    };

    const benchmark = toNumber(form.academic_benchmark);
    const lowMin = toNumber(form.gap_severity.low_min);
    const moderateMin = toNumber(form.gap_severity.moderate_min);
    const riskModerate = toNumber(form.risk_categories.moderate_min);
    const riskHigh = toNumber(form.risk_categories.high_min);

    return (
        <div className="flex flex-col gap-6">
            <div className="sticky top-16 z-20 -mx-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                <p className="text-sm text-slate-600">{dirty ? 'You have unsaved changes. Saving recalculates every risk score and analytic.' : 'All changes saved.'}</p>
                <div className="flex gap-2">
                    <Button variant="ghost" onClick={() => setForm(initial.settings)} disabled={!dirty || saving}>
                        Discard
                    </Button>
                    <Button variant="secondary" icon={RotateCcw} onClick={() => setResetOpen(true)} disabled={saving}>
                        Reset to defaults
                    </Button>
                    <Button icon={Save} onClick={save} loading={saving} disabled={!dirty}>
                        Save settings
                    </Button>
                </div>
            </div>

            {errors.risk_components ? (
                <InfoCallout tone="warning" title="Risk weights">
                    {errors.risk_components[0]}
                </InfoCallout>
            ) : null}

            <div className="grid gap-6 xl:grid-cols-2">
                <Card>
                    <CardHeader title="Institution" icon={Building2} description="Shown in the navigation and on every report." />
                    <div className="px-5 py-4">
                        <TextField label="Institution name" value={form.institution_name} onChange={(value) => set('institution_name', value)} error={error('institution_name')} maxLength={150} />
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Benchmarks and thresholds" icon={Gauge} description="Percentages (1–100)." />
                    <div className="grid gap-4 px-5 py-4 sm:grid-cols-2">
                        <TextField label="Academic performance benchmark" type="number" min="1" max="100" step="0.5" suffix="%" value={form.academic_benchmark} onChange={(value) => set('academic_benchmark', value)} error={error('academic_benchmark')} hint="Learning gaps are measured against this." />
                        <TextField label="Attendance threshold" type="number" min="1" max="100" step="0.5" suffix="%" value={form.attendance_threshold} onChange={(value) => set('attendance_threshold', value)} error={error('attendance_threshold')} />
                        <TextField label="Assignment completion threshold" type="number" min="1" max="100" step="0.5" suffix="%" value={form.assignment_threshold} onChange={(value) => set('assignment_threshold', value)} error={error('assignment_threshold')} />
                        <TextField label="Excellence threshold" type="number" min="1" max="100" step="0.5" suffix="%" value={form.excellence_threshold} onChange={(value) => set('excellence_threshold', value)} error={error('excellence_threshold')} hint="Academic status “Excelling” at or above this." />
                    </div>
                </Card>

                <Card>
                    <CardHeader
                        title="Risk weights"
                        icon={Scale}
                        description="Enabled weights must total 100%. Missing data is never treated as zero: unavailable components are excluded and weights re-normalised."
                        actions={
                            <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${Math.abs(weightTotal - 100) < 0.01 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20'}`}>
                                Total {weightTotal}%
                            </span>
                        }
                    />
                    <div className="flex flex-col gap-4 px-5 py-4">
                        {COMPONENTS.map(([key, label, description]) => (
                            <div key={key} className="grid items-end gap-3 sm:grid-cols-[1fr_8rem]">
                                <Toggle
                                    label={label}
                                    description={description}
                                    checked={form.risk_components[key].enabled}
                                    onChange={(value) => setComponent(key, 'enabled', value)}
                                    disabled={key === 'academic'}
                                />
                                <TextField
                                    label="Weight"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="1"
                                    suffix="%"
                                    value={form.risk_components[key].weight}
                                    onChange={(value) => setComponent(key, 'weight', value)}
                                    disabled={!form.risk_components[key].enabled}
                                    error={error(`risk_components.${key}.weight`) ?? error(`risk_components.${key}.enabled`)}
                                />
                            </div>
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Risk categories" icon={ShieldAlert} description="Score boundaries for the rule-based risk categories (0–100)." />
                    <div className="flex flex-col gap-4 px-5 py-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField label="Moderate risk starts at" type="number" min="1" max="99" value={form.risk_categories.moderate_min} onChange={(value) => setNested('risk_categories', 'moderate_min', value)} error={error('risk_categories.moderate_min')} />
                            <TextField label="High risk starts at" type="number" min="1" max="100" value={form.risk_categories.high_min} onChange={(value) => setNested('risk_categories', 'high_min', value)} error={error('risk_categories.high_min')} />
                        </div>
                        <BandPreview
                            bands={[
                                ['Low', 0, riskModerate, 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'],
                                ['Moderate', riskModerate, riskHigh, 'bg-amber-50 text-amber-800 ring-amber-600/25'],
                                ['High', riskHigh, 100, 'bg-rose-50 text-rose-700 ring-rose-600/20'],
                            ]}
                        />
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Learning-gap severity" icon={Target} description="Bands below the academic benchmark." />
                    <div className="flex flex-col gap-4 px-5 py-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField label="Low severity starts at" type="number" min="1" max="100" suffix="%" value={form.gap_severity.low_min} onChange={(value) => setNested('gap_severity', 'low_min', value)} error={error('gap_severity.low_min')} hint="Must not exceed the benchmark." />
                            <TextField label="Moderate severity starts at" type="number" min="1" max="100" suffix="%" value={form.gap_severity.moderate_min} onChange={(value) => setNested('gap_severity', 'moderate_min', value)} error={error('gap_severity.moderate_min')} hint="Below this is High severity." />
                        </div>
                        <BandPreview
                            bands={[
                                ['Low', lowMin, benchmark, 'bg-amber-50 text-amber-800 ring-amber-600/25'],
                                ['Moderate', moderateMin, lowMin, 'bg-orange-50 text-orange-800 ring-orange-600/25'],
                                ['High', 0, moderateMin, 'bg-rose-50 text-rose-700 ring-rose-600/20'],
                            ]}
                        />
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Generative AI" icon={Sparkles} description="API keys live only in the backend .env file." />
                    <div className="px-5 py-4">
                        <Toggle
                            label="Allow Gemini recommendations"
                            description="When off, only the clearly labelled rule-based fallback can be generated. AI_ENABLED in .env is the master switch."
                            checked={form.ai_enabled}
                            onChange={(value) => set('ai_enabled', value)}
                        />
                    </div>
                </Card>
            </div>

            <AiStatusCard />

            <Card>
                <CardHeader title="Advanced analytics parameters" icon={SlidersHorizontal} description="Read-only here; configured in config/analyzer.php." />
                <div className="grid gap-4 px-5 py-4 text-sm md:grid-cols-3">
                    {Object.entries(initial.advanced).map(([group, values]) => (
                        <div key={group} className="rounded-lg bg-slate-50 p-3">
                            <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">{group}</p>
                            <dl className="flex flex-col gap-1">
                                {Object.entries(values).map(([key, value]) => (
                                    <div key={key} className="flex justify-between gap-2 text-xs">
                                        <dt className="text-slate-500">{key.replace(/_/g, ' ')}</dt>
                                        <dd className="font-medium text-slate-800 tabular-nums">{String(value)}</dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    ))}
                </div>
            </Card>

            <ConfirmDialog
                open={resetOpen}
                onClose={() => setResetOpen(false)}
                onConfirm={reset}
                loading={resetting}
                title="Reset all settings to defaults?"
                confirmLabel="Reset settings"
                message="Benchmarks, thresholds, risk weights, categories, severity bands and the AI toggle return to the defaults in config/analyzer.php. Every risk score is recalculated. Imported data is not affected."
            />
        </div>
    );
}

export default function SettingsPage() {
    const state = useApi((signal) => settingsService.get(signal), []);

    return (
        <div className="flex flex-col gap-6">
            <PageHeader title="Settings" description="Configure the institution name, benchmarks, risk weights and categories, learning-gap bands and AI usage." />
            <AsyncContent state={state} loadingLabel="Loading settings…" errorTitle="Settings could not be loaded">
                {(data) => <SettingsForm initial={data} onSaved={(next) => state.setData(next)} />}
            </AsyncContent>
        </div>
    );
}
