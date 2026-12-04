<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseKey extends Model
{
    protected $fillable = ['name', 'status'];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }
}
