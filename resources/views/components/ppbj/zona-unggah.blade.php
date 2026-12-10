{{-- Pembungkus lama: kini memakai komponen unggah standar (multi-berkas) <x-unggah-berkas> --}}
@props(['name', 'judul', 'wajib' => false, 'accept' => '.pdf,.xlsx,.jpg,.jpeg'])

<x-unggah-berkas :name="$name" :judul="$judul" :wajib="$wajib" :accept="$accept" />
