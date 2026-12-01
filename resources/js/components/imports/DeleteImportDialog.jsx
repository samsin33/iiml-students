import { useState } from 'react';
import { useLookups } from '../../hooks/useLookups';
import { importService } from '../../services/importService';
import { ConfirmDialog } from '../common/Modal';
import { useToast } from '../common/Toast';

export function DeleteImportDialog({ batch, onClose, onDeleted }) {
    const toast = useToast();
    const { refresh } = useLookups();
    const [deleting, setDeleting] = useState(false);

    const confirm = async () => {
        setDeleting(true);

        try {
            const response = await importService.remove(batch.id);
            toast.success(response.message);
            refresh();
            onDeleted?.();
            onClose();
        } catch (error) {
            toast.error(error.message, { title: 'Delete failed' });
        } finally {
            setDeleting(false);
        }
    };

    return (
        <ConfirmDialog
            open={batch !== null}
            onClose={onClose}
            onConfirm={confirm}
            loading={deleting}
            danger
            title={`Delete import #${batch?.id}?`}
            confirmLabel="Delete import"
            message={`This permanently removes the ${batch?.summary?.imported_rows ?? 0} result(s), attendance metrics and issue log from “${batch?.original_filename}”. Students, topics or assessments left without data are also removed, and every analytic is recalculated.`}
        />
    );
}
