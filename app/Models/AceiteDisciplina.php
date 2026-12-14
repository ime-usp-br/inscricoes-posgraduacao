<?php

namespace App\Models;

use App\Enums\AceiteDisciplinaDecisao;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class AceiteDisciplina extends Model implements Auditable
{
    /** @use HasFactory<\Database\Factories\AceiteDisciplinaFactory> */
    use AuditableTrait, HasFactory;

    protected $table = 'aceite_disciplinas';

    protected $fillable = [
        'aceite_inscricao_id',
        'slot',
        'disciplina_ofertada_id',
        'decisao',
    ];

    protected $casts = [
        'decisao' => AceiteDisciplinaDecisao::class,
    ];

    /**
     * @phpstan-return BelongsTo<AceiteInscricao, $this>
     */
    public function aceiteInscricao(): BelongsTo
    {
        return $this->belongsTo(AceiteInscricao::class);
    }

    /**
     * @phpstan-return BelongsTo<DisciplinaOfertada, $this>
     */
    public function disciplinaOfertada(): BelongsTo
    {
        return $this->belongsTo(DisciplinaOfertada::class);
    }
}
