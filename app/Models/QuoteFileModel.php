<?php

namespace App\Models;

use CodeIgniter\Model;

/** Files attached to a quote when it is passed to order. They show on the quote and on its order. */
class QuoteFileModel extends Model
{
    public const FILE_TYPES = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'heic', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'dxf', 'dwg', 'zip'];
    public const FILE_MAX_MB = 10;
    public const FILES_MAX   = 20;

    protected $table         = 'quote_files';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['quote_id', 'name', 'stored_name', 'mime', 'size', 'uploaded_by', 'created_at'];

    public static function fileDir(): string
    {
        return WRITEPATH . 'uploads/quote-files/';
    }

    /** Is the table there? (false until the migration runs: the pages keep working without attachments) */
    public static function ready(): bool
    {
        return \Config\Database::connect()->tableExists('quote_files');
    }

    /** The quote's files, oldest first, ready for the views / JSON. $base: 'quotes' or 'orders' (download link under that menu). */
    public function forQuote(int $quoteId, string $base = 'quotes'): array
    {
        if (! self::ready()) {
            return [];
        }
        $rows = $this->db->table('quote_files f')->select('f.*, u.name AS uploader')
            ->join('users u', 'u.id = f.uploaded_by', 'left')
            ->where('f.quote_id', $quoteId)->orderBy('f.id')->get()->getResultArray();

        return array_map(static fn ($f) => [
            'id'   => (int) $f['id'],
            'name' => $f['name'],
            'size' => (int) $f['size'],
            'ext'  => strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)),
            'by'   => (string) ($f['uploader'] ?? ''),
            'at'   => $f['created_at'] ? date('M j, Y g:i A', strtotime($f['created_at'])) : '',
            'url'  => site_url(($base === 'orders' ? 'orders' : 'quotes') . '/files/' . $f['id']),
        ], $rows);
    }

    /** Removes the quote's files from disk and from the table (when the quote is deleted). */
    public function removeAll(int $quoteId): void
    {
        if (! self::ready()) {
            return;
        }
        foreach ($this->where('quote_id', $quoteId)->findAll() as $f) {
            @unlink(self::fileDir() . $f['stored_name']);
        }
        $this->where('quote_id', $quoteId)->delete();
    }

    /** "1.2 MB" */
    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
