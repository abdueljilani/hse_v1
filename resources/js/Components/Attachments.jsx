import React, { useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import TrashIcon from './TrashIcon';

const formatSize = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const extOf = (name) => (name.split('.').pop() || '').toUpperCase().slice(0, 4);

const UploadIcon = () => (
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M12 16V4" /><path d="m7 9 5-5 5 5" /><path d="M20 16.5V19a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2.5" />
    </svg>
);
const CameraIcon = () => (
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" />
    </svg>
);
const FileIcon = ({ ext }) => (
    <span className="att-file-icon"><span>{ext}</span></span>
);

/** Picker for new files: drag & drop, file chooser, camera capture (mobile), previews. */
export function AttachmentPicker({ files, onChange, labels: l, limits = {}, error }) {
    const fileInput = useRef(null);
    const cameraInput = useRef(null);
    const [dragging, setDragging] = useState(false);
    const maxFiles = limits.max_files || 10;

    const previews = useMemo(() => files.map((f) => (f.type.startsWith('image/') ? URL.createObjectURL(f) : null)), [files]);
    useEffect(() => () => previews.forEach((u) => u && URL.revokeObjectURL(u)), [previews]);

    const add = (list) => {
        const incoming = Array.from(list || []);
        if (incoming.length) onChange([...files, ...incoming].slice(0, maxFiles));
    };

    return (
        <div className="att-picker">
            <div
                className={`att-drop${dragging ? ' dragging' : ''}`}
                onDragOver={(e) => { e.preventDefault(); setDragging(true); }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => { e.preventDefault(); setDragging(false); add(e.dataTransfer.files); }}
            >
                <span className="att-drop-icon"><UploadIcon /></span>
                <strong>{l.drop_files_here}</strong>
                <small>{(l.attachments_limits || '').replace(':count', maxFiles).replace(':size', limits.max_mb || 10)}</small>
                <div className="att-drop-actions">
                    <button type="button" className="react-secondary" onClick={() => fileInput.current?.click()}>{l.add_files}</button>
                    <button type="button" className="react-secondary att-camera" onClick={() => cameraInput.current?.click()}><CameraIcon />{l.take_photo}</button>
                </div>
                <input ref={fileInput} type="file" multiple hidden accept={limits.accept} onChange={(e) => { add(e.target.files); e.target.value = ''; }} />
                <input ref={cameraInput} type="file" hidden accept="image/*" capture="environment" onChange={(e) => { add(e.target.files); e.target.value = ''; }} />
            </div>
            {error && <small className="sn-error">{error}</small>}
            {files.length > 0 && (
                <ul className="att-grid">
                    {files.map((f, i) => (
                        <li key={`${f.name}-${i}`} className="att-item">
                            {previews[i] ? <img src={previews[i]} alt="" /> : <FileIcon ext={extOf(f.name)} />}
                            <div className="att-meta"><span title={f.name}>{f.name}</span><small>{formatSize(f.size)}</small></div>
                            <button type="button" className="att-remove" aria-label={l.remove} title={l.remove} onClick={() => onChange(files.filter((_, j) => j !== i))}>×</button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** Existing attachments of a report, with optional upload + delete. */
export function AttachmentGallery({ report, labels: l, limits, canAttach }) {
    const { auth, errors = {} } = usePage().props;
    const user = auth?.user;
    const isStaff = user && ['admin', 'hse_officer', 'hse_manager'].includes(user.role);
    const [files, setFiles] = useState([]);
    const [uploading, setUploading] = useState(false);
    const items = report.attachments || [];

    const upload = () => router.post(`/hse-reports/${report.id}/attachments`, { attachments: files }, {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => setUploading(true),
        onFinish: () => setUploading(false),
        onSuccess: () => setFiles([]),
    });

    const canDelete = (a) => isStaff || (Number(a.user_id) === Number(user?.id) && ['new', 'returned'].includes(report.status));
    const uploadError = errors.attachments || Object.entries(errors).find(([k]) => k.startsWith('attachments.'))?.[1];

    return (
        <section className="sn-section att-section">
            <header className="sn-section-head">
                <span className="sn-section-icon"><CameraIcon /></span>
                <div><h2>{l.attachments}{items.length > 0 && <span className="att-count">{items.length}</span>}</h2><p>{l.attachments_hint}</p></div>
            </header>
            <div className="sn-section-body">
                {items.length ? (
                    <ul className="att-grid">
                        {items.map((a) => (
                            <li key={a.id} className="att-item">
                                <a href={a.url} target="_blank" rel="noreferrer" className="att-link">
                                    {a.is_image ? <img src={a.url} alt={a.original_name} loading="lazy" /> : <FileIcon ext={extOf(a.original_name)} />}
                                </a>
                                <div className="att-meta">
                                    <a href={a.url} target="_blank" rel="noreferrer" title={a.original_name}>{a.original_name}</a>
                                    <small>{formatSize(a.size)}{a.user?.name ? ` · ${l.uploaded_by}: ${a.user.name}` : ''}</small>
                                </div>
                                {canDelete(a) && (
                                    <button type="button" className="att-remove att-remove-danger" aria-label={l.remove} title={l.remove}
                                        onClick={() => confirm(l.confirm_delete_attachment) && router.delete(`/hse-reports/${report.id}/attachments/${a.id}`, { preserveScroll: true })}>
                                        <TrashIcon size={14} />
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : <p className="att-empty">{l.no_attachments}</p>}

                {canAttach && (
                    <>
                        <AttachmentPicker files={files} onChange={setFiles} labels={l} limits={limits} error={uploadError} />
                        {files.length > 0 && (
                            <div className="att-upload-bar">
                                <button type="button" className="react-primary" disabled={uploading} onClick={upload}>{uploading ? l.uploading : `${l.upload} (${files.length})`}</button>
                            </div>
                        )}
                    </>
                )}
            </div>
        </section>
    );
}
