<?php

namespace Bildvitta\IssCrm\Models\Customer;

use Bildvitta\IssCrm\Models\DocumentType;
use Bildvitta\IssCrm\Traits\UsesCrmDB;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

class Document extends Model
{
    use SoftDeletes;
    use UsesCrmDB;

    protected $connection = 'iss-crm';

    protected $table = 'customer_documents';

    protected $guard_name = 'web';

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->uuid = (string) Uuid::uuid4();
        });
    }

    public function getRouteKeyName()
    {
        return 'uuid';
    }

    public function document_type()
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id', 'id')->withTrashed();
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id')->withoutGlobalScopes()->withTrashed();
    }

    protected function file(): Attribute
    {
        return new Attribute(
            get: function ($value) {
                if (! $value) {
                    return $value;
                }

                // Se conteúdo do campo for uma URL válida, retorna o valor original
                $url = preg_replace_callback(
                    '/%(?![a-f\d]{2})|[^a-z\d\-._~:\/?#\[\]@!$&\'()*+,;=%]/i',
                    static fn ($match) => rawurlencode($match[0]),
                    trim($value)
                );
                if (filter_var($url, FILTER_VALIDATE_URL)) {
                    return $value;
                }

                // Usa o disco do crm ou o disco padrão
                // (cai no disco padrão se o disco crm não existir ou não contiver o arquivo)
                try {
                    $storage = Storage::disk('crm');

                    if (! $storage->exists($value)) {
                        $storage = Storage::disk();
                    }
                } catch (\Throwable $e) {
                    $storage = Storage::disk();
                }

                // Retorna o path original se o driver não suporta URLs temporárias
                // (providesTemporaryUrls só existe a partir do Laravel 9)
                if (method_exists($storage, 'providesTemporaryUrls') && ! $storage->providesTemporaryUrls()) {
                    return $value;
                }

                $expiresAt = now()->addDays(7);

                $fileName = basename($value);

                try {
                    $mimeType = $storage->mimeType($value);
                } catch (\Throwable $e) {
                    $mimeType = null;
                }

                try {
                    return $storage->temporaryUrl(
                        $value,
                        $expiresAt,
                        [
                            'ResponseContentDisposition' => 'inline; filename="'.$fileName.'"',
                            'ResponseContentType' => $mimeType ?: 'application/octet-stream',
                        ]
                    );
                } catch (\RuntimeException $e) {
                    // Driver sem suporte a URLs temporárias
                    return $value;
                }
            },
            set: function ($value) {
                if (empty($value)) {
                    return $value;
                }
                if (filter_var($value, FILTER_VALIDATE_URL)) {
                    $path = parse_url($value, PHP_URL_PATH);

                    return ltrim($path, '/');
                }

                return $value;
            },
        );
    }
}
