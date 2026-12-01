import { FileSpreadsheet, UploadCloud, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { formatBytes } from '../../utils/format';

/**
 * Drag-and-drop or click-to-select file input with client-side type and size checks.
 * The server validates again (content sniffing, extension, size); these checks only give fast feedback.
 */
export function FileDropzone({ file, onChange, maxSizeKb = 10240, accepted = ['csv', 'xlsx'], disabled = false }) {
    const inputId = useId();
    const inputRef = useRef(null);
    const [dragging, setDragging] = useState(false);
    const [error, setError] = useState(null);

    const select = (candidate) => {
        if (!candidate) {
            return;
        }

        const extension = candidate.name.split('.').pop()?.toLowerCase();

        if (!accepted.includes(extension)) {
            setError(`“${candidate.name}” is not supported. Choose a ${accepted.map((item) => `.${item}`).join(' or ')} file.`);
            onChange(null);

            return;
        }

        if (candidate.size > maxSizeKb * 1024) {
            setError(`The file is ${formatBytes(candidate.size)}; the maximum is ${formatBytes(maxSizeKb * 1024)}.`);
            onChange(null);

            return;
        }

        if (candidate.size === 0) {
            setError('The file is empty.');
            onChange(null);

            return;
        }

        setError(null);
        onChange(candidate);
    };

    const onDrop = (event) => {
        event.preventDefault();
        setDragging(false);

        if (!disabled) {
            select(event.dataTransfer.files?.[0]);
        }
    };

    return (
        <div className="flex flex-col gap-2">
            <label
                htmlFor={inputId}
                onDragOver={(event) => {
                    event.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={onDrop}
                className={`flex cursor-pointer flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed px-6 py-10 text-center transition-colors ${
                    dragging ? 'border-indigo-400 bg-indigo-50' : 'border-slate-300 bg-slate-50/60 hover:border-indigo-300 hover:bg-indigo-50/40'
                } ${disabled ? 'pointer-events-none opacity-60' : ''}`}
            >
                <span className="flex size-12 items-center justify-center rounded-full bg-white text-indigo-500 shadow-sm ring-1 ring-slate-200">
                    <UploadCloud className="size-6" aria-hidden="true" />
                </span>
                <span>
                    <span className="block text-sm font-semibold text-slate-900">Drag and drop your dataset here, or click to browse</span>
                    <span className="mt-1 block text-xs text-slate-500">
                        {accepted.map((item) => item.toUpperCase()).join(' or ')} · up to {formatBytes(maxSizeKb * 1024)}
                    </span>
                </span>
                <input
                    ref={inputRef}
                    id={inputId}
                    type="file"
                    accept={accepted.map((item) => `.${item}`).join(',')}
                    className="sr-only"
                    disabled={disabled}
                    onChange={(event) => {
                        select(event.target.files?.[0]);
                        event.target.value = '';
                    }}
                />
            </label>

            {file ? (
                <div className="flex items-center gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-200">
                    <FileSpreadsheet className="size-5 shrink-0 text-emerald-600" aria-hidden="true" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-slate-900">{file.name}</p>
                        <p className="text-xs text-slate-500">{formatBytes(file.size)}</p>
                    </div>
                    <button type="button" onClick={() => onChange(null)} disabled={disabled} className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Remove selected file">
                        <X className="size-4" aria-hidden="true" />
                    </button>
                </div>
            ) : null}

            {error ? (
                <p role="alert" className="text-sm text-rose-600">
                    {error}
                </p>
            ) : null}
        </div>
    );
}
