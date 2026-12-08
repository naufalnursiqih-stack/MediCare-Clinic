<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * File hasil pemeriksaan unit (foto/PDF). Isi file disimpan base64 di kolom `content`
 * dan tidak ikut dimuat saat menampilkan daftar file.
 *
 * @property int $id
 * @property int $visit_station_id
 * @property string $file_name
 * @property string $mime_type
 * @property int $size
 * @property string $content
 * @property string|null $uploaded_by
 */
class StationAttachment extends Model
{
    /** Batas satu file (byte). Permintaan ke hosting dibatasi ±4,5 MB, base64 menambah ±33%. */
    public const MAX_BYTES = 3 * 1024 * 1024;

    /** @var array<int, string> */
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    protected $fillable = ['file_name', 'mime_type', 'size', 'content', 'uploaded_by'];

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /**
     * @return BelongsTo<VisitStation, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(VisitStation::class, 'visit_station_id');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /**
     * @return array{id: int, fileName: string, mimeType: string, size: int, isImage: bool, url: string, uploadedBy: string|null}
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'fileName' => $this->file_name,
            'mimeType' => $this->mime_type,
            'size' => $this->size,
            'isImage' => $this->isImage(),
            'url' => route('cms.units.attachments.show', $this->id),
            'uploadedBy' => $this->uploaded_by,
        ];
    }
}
