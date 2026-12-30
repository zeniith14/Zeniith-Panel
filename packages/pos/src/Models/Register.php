<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;

class Register extends Model
{
    protected $table = 'pos_registers';

    protected $fillable = ['name', 'warehouse_id', 'has_tables', 'is_active'];

    protected function casts(): array
    {
        return ['has_tables' => 'boolean', 'is_active' => 'boolean', 'warehouse_id' => 'integer'];
    }

    public function openSession(): ?Session
    {
        return Session::query()->where('register_id', $this->id)->whereNull('closed_at')->first();
    }
}
