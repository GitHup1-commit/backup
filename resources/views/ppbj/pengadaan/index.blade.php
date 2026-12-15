@extends('layouts.ppbj')

@section('judul_halaman', 'Pengadaan')
@section('menu_aktif', 'pengadaan')

@section('konten')

{{--
    Menu Pengadaan PPBJ: penentuan paket pengadaan dari MAK (FR-16).
    Satu MAK dapat dipecah menjadi lebih dari satu paket melalui tombol "Split Paket" (mirip Split MAK Perencanaan).
    Variabel dari Ppbj\PengadaanController@index: $ringkasan, $baris, $total, $paginasi, $filter.
--}}

@php
    $kolom = [
        ['label' => 'No Surat / Unit', 'tipe' => 'surat', 'kunci' => 'no_surat', 'lebar' => 'w-[225px]'],
        ['label' => 'MAK', 'tipe' => 'teks', 'kunci' => 'mak'],
        ['label' => 'Nilai Permohonan', 'tipe' => 'teks', 'kunci' => 'nilai_alokasi', 'lebar' => 'w-[140px]'],
        ['label' => 'Nilai Paket', 'tipe' => 'teks', 'kunci' => 'nilai_paket', 'lebar' => 'w-[130px]'],
        ['label' => 'Sisa', 'tipe' => 'teks', 'kunci' => 'nilai_sisa', 'lebar' => 'w-[130px]'],
        ['label' => 'Paket', 'tipe' => 'teks', 'kunci' => 'jumlah_paket', 'lebar' => 'w-[70px]'],
        ['label' => 'Status', 'tipe' => 'status', 'kunci' => 'status', 'lebar' => 'w-[132px]'],
    ];

    $pilStatus = [
        'belum' => ['BELUM', 'bg-[#fef3c7] text-[#f0a30a]'],
        'sudah' => ['BERPAKET', 'bg-[#d9f5e5] text-[#1fa35c]'],
        'tidak' => ['TIDAK DIPAKAI', 'bg-gray-100 text-gray-500'],
    ];
@endphp

<x-ppbj.dashboard :ringkasan="$ringkasan" judul-tabel="Penentuan Paket Pengadaan" :kolom="$kolom" :baris="$baris"
                  :pil-status="$pilStatus" :total="$total" :paginasi="$paginasi" label-total="MAK" :filter="$filter" :opsi-filter="$opsiFilter ?? null"
                  :url-halaman="route('ppbj.pengadaan.index')" rute-detail="ppbj.paket.split" label-aksi="Split Paket" satuan="MAK" />

@endsection
