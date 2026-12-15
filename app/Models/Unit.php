<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    protected $table = 'units';

    protected $primaryKey = 'Id_unit';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'Nama_unit',
    ];

    /** Relasi HasMany: pengguna di unit ini (banyak User). */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'Id_unit', 'Id_unit');
    }
}
