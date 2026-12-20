<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FailedJob extends Model
{
    protected $table = 'failed_jobs';

    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'connection',
        'queue',
        'payload',
        'exception',
        'failed_at',
    ];

    protected $casts = [
        'failed_at' => 'datetime',
    ];

    public function nomeDoJob(): string
    {
        $decoded = json_decode((string) $this->payload, true);

        if (is_array($decoded)) {
            $displayName = $decoded['displayName'] ?? null;

            if (is_string($displayName) && $displayName !== '') {
                return class_basename($displayName);
            }
        }

        return 'Job desconhecido';
    }

    public function payloadFormatado(): string
    {
        $decoded = json_decode((string) $this->payload, true);

        if (! is_array($decoded)) {
            return (string) $this->payload;
        }

        $json = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? (string) $this->payload : $json;
    }
}
