import { CalendarDays, ClipboardCheck, Dumbbell } from 'lucide-react';
import { EmptyLine, GapList, Paragraphs, RecommendationList, Section, StrengthList } from './Sections';

/**
 * Personalised student recommendations (same structure for Gemini output and the fallback).
 */
export function RecommendationView({ content }) {
    return (
        <div className="flex flex-col gap-6">
            <Section title="Academic summary">
                <Paragraphs text={content.summary} />
            </Section>

            <div className="grid gap-6 lg:grid-cols-2">
                <Section title="Strengths" count={content.strengths?.length}>
                    <StrengthList items={content.strengths} />
                </Section>
                <Section title="Priority subjects" count={content.priority_subjects?.length}>
                    {content.priority_subjects?.length ? (
                        <ul className="flex flex-col gap-2">
                            {content.priority_subjects.map((item, index) => (
                                <li key={index} className="rounded-lg bg-white p-3 ring-1 ring-slate-200">
                                    <p className="text-sm font-medium text-slate-900">{item.subject}</p>
                                    <p className="text-xs leading-5 text-slate-500">{item.reason}</p>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <EmptyLine />
                    )}
                </Section>
            </div>

            <Section title="Learning gaps (evidence)" count={content.learning_gaps?.length}>
                <GapList items={content.learning_gaps} />
            </Section>

            <Section title="Study recommendations (suggestions)" count={content.recommendations?.length}>
                <RecommendationList items={content.recommendations} />
            </Section>

            <div className="grid gap-6 lg:grid-cols-2">
                <Section title="Practice activities">
                    {content.practice_activities?.length ? (
                        <ul className="flex flex-col gap-2">
                            {content.practice_activities.map((item, index) => (
                                <li key={index} className="flex gap-2 text-sm text-slate-700">
                                    <Dumbbell className="mt-0.5 size-4 shrink-0 text-indigo-400" aria-hidden="true" />
                                    <span>
                                        <span className="font-medium text-slate-900">{item.topic}: </span>
                                        {item.activity}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <EmptyLine />
                    )}
                </Section>
                <Section title="Follow-up assessments">
                    {content.follow_up_assessments?.length ? (
                        <ul className="flex flex-col gap-2">
                            {content.follow_up_assessments.map((item, index) => (
                                <li key={index} className="flex gap-2 text-sm text-slate-700">
                                    <ClipboardCheck className="mt-0.5 size-4 shrink-0 text-indigo-400" aria-hidden="true" />
                                    <span>
                                        <span className="font-medium text-slate-900">{item.topic}: </span>
                                        {item.suggestion} <span className="text-slate-500">({item.timing})</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <EmptyLine />
                    )}
                </Section>
            </div>

            <Section title="Personalised study plan">
                {content.study_plan?.length ? (
                    <ol className="relative flex flex-col gap-3 border-l border-slate-200 pl-5">
                        {content.study_plan.map((item) => (
                            <li key={item.day} className="relative">
                                <span className="absolute top-0.5 -left-[27px] flex size-3.5 items-center justify-center rounded-full bg-white ring-2 ring-indigo-400" aria-hidden="true" />
                                <p className="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500">
                                    <CalendarDays className="size-3.5" aria-hidden="true" />
                                    Day {item.day}
                                    {item.focus ? <span className="font-medium text-slate-700">· {item.focus}</span> : null}
                                    <span className="font-normal">· {item.duration_minutes} min</span>
                                </p>
                                <p className="mt-0.5 text-sm text-slate-700">{item.activity}</p>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <EmptyLine />
                )}
            </Section>

            <Section title="Summary for the teacher">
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
