<?php

namespace App\Modules\Reports\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ReportVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data_snapshot' => 'array', 'generated_at' => 'datetime'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function filename(): string
    {
        $company = Str::slug($this->report->company->name ?? 'company');

        return "{$company}-{$this->report->type}-v{$this->version}.pdf";
    }
}
