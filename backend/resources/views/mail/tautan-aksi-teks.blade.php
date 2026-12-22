Halo{!! $nama ? ' '.$nama : '' !!},

{!! $tujuan !!}

{!! $label !!}:
{!! $url !!}

Tautan ini berlaku {{ $menit }} menit dan hanya bisa dipakai sekali.
@if ($tokenCadangan)

Cadangan bila tautan tidak bisa dibuka, token reset:
{!! $tokenCadangan !!}
@endif

Jika Anda tidak merasa melakukan ini, abaikan email ini.

{!! $aplikasi !!}
