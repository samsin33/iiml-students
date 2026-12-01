import { ArrowDownRight, ArrowRight, ArrowUpRight, Shuffle } from 'lucide-react';
import { Link } from 'react-router';
import { formatPercent } from '../../utils/format';
import { EmptyLine, GapList, Paragraphs, RecommendationList, Section, StrengthList } from './Sections';

const DIRECTION = {
    improving: [ArrowUpRight, 'text-emerald-600', 'Improving'],
    declining: [ArrowDownRight, 'text-rose-600', 'Declining'],
    stable: [ArrowRight, 'text-slate-500', 'Stable'],
    mixed: [Shuffle, 'text-violet-600', 'Mixed'],
};

/**
 * Class-level or institution-level insights (Gemini output or the labelled fallback).
 */
export function InsightsView({ content }) {
    return (
        <div className="flex flex-col gap-6">
            <Section title="Overall performance">
                <Paragraphs text={content.summary} />
            </Section>

            <div className="grid gap-6 lg:grid-cols-2">
                <Section title="Subjects needing additional teaching attention" count={content.subjects_needing_attention?.length}>
                    {content.subjects_needing_attention?.length ? (
                        <ul className="flex flex-col gap-2">
                            {content.subjects_needing_attention.map((item, index) => (
                                <li key={index} className="rounded-lg bg-white p-3 ring-1 ring-slate-200">
                                    <p className="flex items-center justify-between gap-2 text-sm font-medium text-slate-900">
                                        {item.subject}
                                        <span className="tabular-nums">{formatPercent(item.observed_performance)}</span>
                                    </p>
                                    <p className="text-xs leading-5 text-slate-500">{item.reason}</p>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <EmptyLine />
                    )}
                </Section>
                <Section title="Strengths" count={content.strengths?.length}>
                    <StrengthList items={content.strengths} />
                </Section>
            </div>

            <Section title="Common learning gaps (evidence)" count={content.learning_gaps?.length}>
                <GapList items={content.learning_gaps} />
            </Section>

            <Section title="Improving and declining areas" count={content.trend_observations?.length}>
                {content.trend_observations?.length ? (
                    <ul className="flex flex-col gap-2">
                        {content.trend_observations.map((item, index) => {
                            const [Icon, color, label] = DIRECTION[item.direction] ?? DIRECTION.stable;

                            return (
                                <li key={index} className="flex gap-2 text-sm text-slate-700">
                                    <Icon className={`mt-0.5 size-4 shrink-0 ${color}`} aria-hidden="true" />
                                    <span>
                                        <span className="font-medium text-slate-900">
                                            {item.area} ({label.toLowerCase()}):{' '}
                                        </span>
                                        {item.evidence}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <EmptyLine>No clear improving or declining areas.</EmptyLine>
                )}
            </Section>

            <Section title="Recommended teaching interventions (suggestions)" count={content.recommendations?.length}>
                <RecommendationList items={content.recommendations} />
            </Section>

            <Section title="Students requiring teacher review" count={content.students_for_review?.length}>
                {content.students_for_review?.length ? (
                    <ul className="flex flex-col divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
                        {content.students_for_review.map((item) => (
                            <li key={item.learner_ref} className="flex flex-col gap-0.5 p-3">
                                <p className="text-sm">
                                    <Link to={`/students/${item.student_id}`} className="font-medium text-indigo-600 hover:text-indigo-500">
                                        {item.student_name}
                                    </Link>
                                    <span className="ml-2 text-xs text-slate-500">
                                        {item.student_code} · shared with the AI only as “{item.learner_ref}”
                                    </span>
                                </p>
                                <p className="text-xs leading-5 text-slate-500">{item.reason}</p>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <EmptyLine>No students flagged for review.</EmptyLine>
                )}
            </Section>

            <Section title="Summary for teachers and leaders">
                <div className="rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200">
                    <Paragraphs text={content.teacher_summary} />
                </div>
            </Section>

            <Section title="Limitations">
                <ul className="list-disc space-y-1 pl-5 text-xs leading-5 text-slate-500">
                    {(content.limitations ?? []).map((item, index) => (
                        <li key={index}>{item}</li>
                    ))}
                </ul>
            </Section>
        </div>
    );
}
