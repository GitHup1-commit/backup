<x-mail::message>
# {{ $judul }}

Yth. {{ $nama ?: 'Pengguna SIMPATIK-PBJ' }},

{{ $pesan }}

@if ($tautan)
<x-mail::button :url="$tautan">
Buka di SIMPATIK-PBJ
</x-mail::button>
@endif

Email ini dikirim otomatis oleh SIMPATIK-PBJ. Mohon tidak membalas email ini.

Salam,<br>
{{ config('simpatik.instansi') }}
</x-mail::message>
