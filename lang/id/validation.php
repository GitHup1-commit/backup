<?php

/*
 * Pesan validasi Bahasa Indonesia untuk seluruh SIMPATIK-PBJ.
 * :attribute otomatis memakai nama isian (garis bawah menjadi spasi) atau nama pada bagian 'attributes'.
 */
return [
    'accepted' => ':Attribute wajib disetujui.',
    'after' => ':Attribute harus tanggal setelah :date.',
    'after_or_equal' => ':Attribute harus tanggal yang sama atau setelah :date.',
    'array' => ':Attribute harus berupa daftar.',
    'before' => ':Attribute harus tanggal sebelum :date.',
    'before_or_equal' => ':Attribute tidak boleh melewati :date.',
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
        'file' => 'Ukuran :attribute harus antara :min dan :max KB.',
        'string' => ':Attribute harus antara :min dan :max karakter.',
        'array' => ':Attribute harus berisi :min sampai :max item.',
    ],
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi salah.',
    'date' => ':Attribute bukan tanggal yang valid.',
    'date_format' => ':Attribute tidak sesuai format :format.',
    'different' => ':Attribute dan :other harus berbeda.',
    'digits' => ':Attribute harus :digits digit.',
    'digits_between' => ':Attribute harus :min sampai :max digit.',
    'distinct' => ':Attribute memiliki nilai yang sama dengan isian lain.',
    'email' => ':Attribute harus alamat email yang valid.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'extensions' => ':Attribute harus berekstensi: :values.',
    'file' => ':Attribute harus berupa berkas.',
    'filled' => ':Attribute wajib diisi.',
    'gt' => ['numeric' => ':Attribute harus lebih dari :value.', 'file' => ':Attribute harus lebih dari :value KB.', 'string' => ':Attribute harus lebih dari :value karakter.', 'array' => ':Attribute harus lebih dari :value item.'],
    'gte' => ['numeric' => ':Attribute minimal :value.', 'file' => ':Attribute minimal :value KB.', 'string' => ':Attribute minimal :value karakter.', 'array' => ':Attribute minimal :value item.'],
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'integer' => ':Attribute harus bilangan bulat.',
    'lt' => ['numeric' => ':Attribute harus kurang dari :value.', 'file' => ':Attribute harus kurang dari :value KB.', 'string' => ':Attribute harus kurang dari :value karakter.', 'array' => ':Attribute harus kurang dari :value item.'],
    'lte' => ['numeric' => ':Attribute maksimal :value.', 'file' => ':Attribute maksimal :value KB.', 'string' => ':Attribute maksimal :value karakter.', 'array' => ':Attribute maksimal :value item.'],
    'max' => [
        'numeric' => ':Attribute maksimal :max.',
        'file' => 'Ukuran :attribute maksimal :max KB.',
        'string' => ':Attribute maksimal :max karakter.',
        'array' => ':Attribute maksimal :max item.',
    ],
    'mimes' => ':Attribute harus berkas berjenis: :values.',
    'mimetypes' => ':Attribute harus berkas berjenis: :values.',
    'min' => [
        'numeric' => ':Attribute minimal :min.',
        'file' => 'Ukuran :attribute minimal :min KB.',
        'string' => ':Attribute minimal :min karakter.',
        'array' => ':Attribute minimal berisi :min item.',
    ],
    'not_in' => ':Attribute yang dipilih tidak valid.',
    'numeric' => ':Attribute harus berupa angka.',
    'password' => [
        'letters' => ':Attribute harus berisi huruf.',
        'mixed' => ':Attribute harus berisi huruf besar dan huruf kecil.',
        'numbers' => ':Attribute harus berisi angka.',
        'symbols' => ':Attribute harus berisi simbol.',
        'uncompromised' => ':Attribute ini pernah bocor di internet. Gunakan kata sandi lain.',
    ],
    'present' => ':Attribute wajib ada.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi bila :other adalah :value.',
    'required_unless' => ':Attribute wajib diisi kecuali :other adalah :values.',
    'required_with' => ':Attribute wajib diisi bila :values diisi.',
    'required_without' => ':Attribute wajib diisi bila :values kosong.',
    'same' => ':Attribute dan :other harus sama.',
    'size' => [
        'numeric' => ':Attribute harus :size.',
        'file' => 'Ukuran :attribute harus :size KB.',
        'string' => ':Attribute harus :size karakter.',
        'array' => ':Attribute harus berisi :size item.',
    ],
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah digunakan.',
    'uploaded' => ':Attribute gagal diunggah.',
    'url' => 'Format :attribute tidak valid.',

    'custom' => [],

    // Nilai khusus yang ditampilkan dalam pesan (mis. "today" -> "hari ini")
    'values' => [
        'tanggal_penerimaan' => ['today' => 'hari ini'],
        'tanggal_pembayaran' => ['today' => 'hari ini'],
        'tanggal' => ['today' => 'hari ini'],
    ],

    'attributes' => [
        'email' => 'email',
        'password' => 'kata sandi',
        'tanggal_penerimaan' => 'tanggal penerimaan',
    ],
];
