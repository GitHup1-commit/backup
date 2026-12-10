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
        ['label' => 'No Surat / Unit', 'tipe' => 'surat', 'kunci' => 'no_surat', 'lebar' => 'w-[230px]'],
        ['label' => 'Mata Anggaran (MAK)', 'tipe' => 'teks', 'kunci' => 'mak'],
        ['label' => 'Nilai Permohonan', 'tipe' => 'teks', 'kunci' => 'nilai_alokasi', 'lebar' => 'w-[150px]'],
        ['label' => 'Paket MAK Ini', 'tipe' => 'teks', 'kunci' => 'nilai_paket', 'lebar' => 'w-[140px]'],
        ['label' => 'Sisa Permohonan', 'tipe' => 'teks', 'kunci' => 'nilai_sisa', 'lebar' => 'w-[140px]'],
        ['label' => 'Paket', 'tipe' => 'teks', 'kunci' => 'jumlah_paket', 'lebar' => 'w-[80px]'],
        ['label' => 'Status', 'tipe' => 'status', 'kunci' => 'status', 'lebar' => 'w-[120px]'],
    ];

    $pilStatus = [
        'belum' => ['BELUM', 'bg-[#fef3c7] text-[#f0a30a]'],
        'sudah' => ['BERPAKET', 'bg-[#d9f5e5] text-[#1fa35c]'],
    ];
@endphp

<x-ppbj.dashboard :ringkasan="$ringkasan" judul-tabel="Penentuan Paket Pengadaan" :kolom="$kolom" :baris="$baris"
                  :pil-status="$pilStatus" :total="$total" :paginasi="$paginasi" label-total="MAK" :filter="$filter" :opsi-filter="$opsiFilter ?? null"
                  :url-halaman="route('ppbj.pengadaan.index')" rute-detail="ppbj.paket.split" label-aksi="Split Paket" satuan="MAK" />

@endsection
