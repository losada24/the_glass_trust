<?php

namespace App\Models;

use CodeIgniter\Model;

/** System log rows (see Filters/LogFilter). Only admins can read them. */
class SystemLogModel extends Model
{
    public const SOURCES = ['app' => 'App', 'auth' => 'Sign-in', 'api' => 'API'];

    /** Rows older than this are deleted now and then. */
    public const KEEP_DAYS = 180;

    protected $table         = 'system_logs';
    protected $primaryKey    = 'id';
    protected $useTimestamps = false;
    protected $allowedFields = ['created_at', 'source', 'method', 'path', 'module', 'status', 'ok', 'user_id', 'user_name', 'user_role', 'ip', 'message', 'details'];

    public function prune(): void
    {
        $this->where('created_at <', date('Y-m-d H:i:s', strtotime('-' . self::KEEP_DAYS . ' days')))->delete();
    }
}
