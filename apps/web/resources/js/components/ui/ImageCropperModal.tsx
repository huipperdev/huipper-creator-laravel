import React, { useEffect, useRef, useState } from 'react';

interface ImageCropperModalProps {
    file: File | null;
    aspect: 'square' | 'cover';
    onCancel: () => void;
    onConfirm: (croppedFile: File, focalMeta: { zoom: number; offsetX: number; offsetY: number }) => void;
}

/**
 * PRD Section 07 (CRE-01): Interactive Avatar (1:1) and Cover (16:9) crop & focal-point preview modal.
 */
export function ImageCropperModal({ file, aspect, onCancel, onConfirm }: ImageCropperModalProps) {
    const [objectUrl, setObjectUrl] = useState<string | null>(null);
    const [zoom, setZoom] = useState<number>(1);
    const [offsetX, setOffsetX] = useState<number>(50);
    const [offsetY, setOffsetY] = useState<number>(50);
    const imgRef = useRef<HTMLImageElement | null>(null);

    useEffect(() => {
        if (!file) {
            setObjectUrl(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setObjectUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    if (!file || !objectUrl) return null;

    const handleSave = () => {
        const img = imgRef.current;
        if (!img) {
            onConfirm(file, { zoom, offsetX, offsetY });
            return;
        }
        const outW = aspect === 'square' ? 512 : 1280;
        const outH = aspect === 'square' ? 512 : 720;
        const canvas = document.createElement('canvas');
        canvas.width = outW;
        canvas.height = outH;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            onConfirm(file, { zoom, offsetX, offsetY });
            return;
        }

        const scale = Math.max(outW / img.naturalWidth, outH / img.naturalHeight) * zoom;
        const drawW = img.naturalWidth * scale;
        const drawH = img.naturalHeight * scale;
        const dx = (outW - drawW) * (offsetX / 100);
        const dy = (outH - drawH) * (offsetY / 100);
        ctx.drawImage(img, dx, dy, drawW, drawH);

        canvas.toBlob(
            (blob) => {
                if (!blob) {
                    onConfirm(file, { zoom, offsetX, offsetY });
                    return;
                }
                const nextFile = new File([blob], `cropped_${aspect}.jpg`, { type: 'image/jpeg' });
                onConfirm(nextFile, { zoom, offsetX, offsetY });
            },
            'image/jpeg',
            0.9
        );
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={`Crop ${aspect} image`}
            className="fixed inset-0 z-50 flex items-center justify-center p-4"
            style={{ backgroundColor: 'rgba(0, 0, 0, 0.65)' }}
        >
            <div className="cp-card w-full max-w-lg p-5 space-y-4">
                <h3 className="text-base font-bold">
                    {aspect === 'square' ? 'Crop Profile Avatar (1:1)' : 'Crop Profile Cover (16:9)'}
                </h3>

                <div
                    className={`relative mx-auto overflow-hidden border ${
                        aspect === 'square' ? 'h-56 w-56 rounded-full' : 'h-44 w-full rounded-[12px]'
                    }`}
                    style={{ borderColor: 'var(--cp-border)' }}
                >
                    <img
                        ref={imgRef}
                        src={objectUrl}
                        alt="Crop preview"
                        className="h-full w-full object-cover"
                        style={{
                            transform: `scale(${zoom})`,
                            objectPosition: `${offsetX}% ${offsetY}%`,
                        }}
                    />
                </div>

                <div className="space-y-2 text-xs">
                    <label className="flex items-center justify-between gap-3">
                        <span>Zoom ({zoom.toFixed(1)}x)</span>
                        <input
                            type="range"
                            min={1}
                            max={2.5}
                            step={0.1}
                            value={zoom}
                            onChange={(e) => setZoom(parseFloat(e.target.value))}
                            className="w-48"
                        />
                    </label>
                    <label className="flex items-center justify-between gap-3">
                        <span>Horizontal Focus ({offsetX}%)</span>
                        <input
                            type="range"
                            min={0}
                            max={100}
                            value={offsetX}
                            onChange={(e) => setOffsetX(parseInt(e.target.value, 10))}
                            className="w-48"
                        />
                    </label>
                    <label className="flex items-center justify-between gap-3">
                        <span>Vertical Focus ({offsetY}%)</span>
                        <input
                            type="range"
                            min={0}
                            max={100}
                            value={offsetY}
                            onChange={(e) => setOffsetY(parseInt(e.target.value, 10))}
                            className="w-48"
                        />
                    </label>
                </div>

                <div className="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        onClick={onCancel}
                        className="cp-btn-secondary rounded-[10px] px-4 py-2 text-xs font-medium"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={handleSave}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-xs font-medium"
                    >
                        Apply Crop
                    </button>
                </div>
            </div>
        </div>
    );
}
