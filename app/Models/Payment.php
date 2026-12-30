<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasUuids;

    public const PENDING = 'PENDING';

    public const PAID = 'PAID';

    public const FAILED = 'FAILED';

    /** Argent reçu mais non appliqué (montant différent, entreprise déjà active) : décision humaine. */
    public const REVIEW = 'REVIEW';

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];
}
