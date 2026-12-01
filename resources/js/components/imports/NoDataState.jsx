import { Database, Download, Upload } from 'lucide-react';
import { useState } from 'react';
import { useLookups } from '../../hooks/useLookups';
import { importService } from '../../services/importService';
import { downloadFile } from '../../utils/download';
import { Button, ButtonLink } from '../common/Button';
import { Card } from '../common/Card';
import { EmptyState } from '../common/States';
import { useToast } from '../common/Toast';

/**
 * Shown when no dataset has been imported: upload, import the bundled sample (through the real
 * import pipeline), or download the template.
 */
export function NoDataState({ onImported }) {
    const toast = useToast();
    const { refresh } = useLookups();
    const [importing, setImporting] = useState(false);

    const importSample = async () => {
        setImporting(true);

        try {
            const response = await importService.importSample();
            toast.success(response.message, { title: 'Sample dataset imported' });
            refresh();
            onImported?.();
        } catch (error) {
            toast.error(error.message ?? 'The sample dataset could not be imported.');
        } finally {
            setImporting(false);
        }
    };

    const downloadTemplate = () => downloadFile('/imports/template', { format: 'csv' }).catch((error) => toast.error(error.message));

    return (
        <Card>
            <EmptyState
                icon={Database}
                title="No dataset imported yet"
                description="Upload a CSV or XLSX file of student results to see dashboards, learning gaps, risk scores and AI recommendations. You can also load the synthetic sample dataset (36 fictional students) through the same validated import pipeline."
                actions={
                    <>
                        <ButtonLink to="/upload" icon={Upload}>
                            Upload dataset
                        </ButtonLink>
                        <Button variant="secondary" icon={Database} onClick={importSample} loading={importing}>
                            Import sample dataset
                        </Button>
                        <Button variant="ghost" icon={Download} onClick={downloadTemplate}>
                            Download template
                        </Button>
                    </>
                }
            />
        </Card>
    );
}
