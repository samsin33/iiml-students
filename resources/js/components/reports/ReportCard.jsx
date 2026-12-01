import { FileDown, FileSpreadsheet, FileText } from 'lucide-react';
import { useState } from 'react';
import { useLookups } from '../../hooks/useLookups';
import { reportService } from '../../services/reportService';
import { Button } from '../common/Button';
import { Card } from '../common/Card';
import { Select } from '../common/Fields';
import { useToast } from '../common/Toast';
import { StudentPicker } from './StudentPicker';

export function ReportCard({ report, filters }) {
    const toast = useToast();
    const { lookups } = useLookups();
    const [target, setTarget] = useState('');
    const [busy, setBusy] = useState(null);
    const needsTarget = Boolean(report.needs);
    const path = typeof report.path === 'function' ? report.path(target) : report.path;

    const download = async (format) => {
        setBusy(format);

        try {
            const name = await reportService.download(path, report.filterable ? filters : {}, format);
            toast.success(`${name} downloaded.`);
        } catch (error) {
            toast.error(error.message, { title: `${report.title} failed` });
        } finally {
            setBusy(null);
        }
    };

    return (
        <Card className="flex flex-col">
            <div className="flex flex-1 flex-col gap-3 p-5">
                <div className="flex items-start gap-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <FileText className="size-[18px]" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 className="text-sm font-semibold text-slate-900">{report.title}</h2>
                        <p className="mt-0.5 text-xs leading-5 text-slate-500">{report.description}</p>
                    </div>
                </div>
                {report.needs === 'student' ? <StudentPicker value={target} onChange={setTarget} /> : null}
                {report.needs === 'class' ? (
                    <Select label="Class" value={target} onChange={setTarget} options={(lookups?.classes ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="Select a class…" />
                ) : null}
                <p className="mt-auto text-[11px] text-slate-400">{report.filterable ? 'Uses the filters above.' : 'Not affected by the filters above.'}</p>
            </div>
            <div className="flex gap-2 border-t border-slate-100 px-5 py-3">
                <Button size="sm" icon={FileDown} onClick={() => download('pdf')} loading={busy === 'pdf'} disabled={busy !== null || (needsTarget && !target)}>
                    PDF
                </Button>
                <Button size="sm" variant="secondary" icon={FileSpreadsheet} onClick={() => download('csv')} loading={busy === 'csv'} disabled={busy !== null || (needsTarget && !target)}>
                    CSV
                </Button>
            </div>
        </Card>
    );
}
