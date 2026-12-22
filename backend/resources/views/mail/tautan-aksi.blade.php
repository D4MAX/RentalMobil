<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $subjek }}</title>
<style>
{{-- Gaya dasar tetap inline; bagian ini hanya mode gelap, di klien yang mendukungnya --}}
@media (prefers-color-scheme: dark) {
  .latar { background-color: #1b1b1d !important; }
  .kartu { background-color: #2a2a2d !important; border-color: #47474c !important; }
  .teks { color: #f2f2f3 !important; }
  .redup { color: #c4c4c9 !important; }
  .tautan { color: #f2a274 !important; }
}
</style>
</head>
<body class="latar" style="margin:0; padding:0; background-color:#f1f1f3;">
<div style="display:none; max-height:0; max-width:0; overflow:hidden; opacity:0; font-size:1px; line-height:1px; mso-hide:all;">{{ $label }} di {{ $aplikasi }}. Tautan berlaku {{ $menit }} menit.{!! str_repeat('&nbsp;&zwnj;', 80) !!}</div>
<table role="presentation" class="latar" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f1f3;">
<tr><td align="center" style="padding:32px 12px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; font-family:Arial, Helvetica, sans-serif;">
<tr><td class="kartu" style="padding:32px 28px; background-color:#ffffff; border:1px solid #dcdce0; border-radius:12px;">
<p class="teks" style="margin:0 0 28px 0; font-size:20px; line-height:28px; font-weight:bold; color:#222225;">{{ $aplikasi }}</p>
<p class="teks" style="margin:0 0 12px 0; font-size:16px; line-height:25px; color:#222225;">Halo{{ $nama ? ' '.$nama : '' }},</p>
<p class="teks" style="margin:0 0 28px 0; font-size:16px; line-height:25px; color:#222225;">{{ $tujuan }}</p>
{{-- Tombol aman untuk klien email: tabel + tautan berlatar, gaya inline --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr><td align="center" height="48" bgcolor="#c2581a" style="height:48px; border-radius:8px; background-color:#c2581a;">
<a href="{{ $url }}" target="_blank" style="display:inline-block; padding:14px 28px; font-size:16px; font-weight:bold; line-height:20px; color:#ffffff; text-decoration:none; border-radius:8px; background-color:#c2581a;">{{ $label }}</a>
</td></tr>
</table>
<p class="teks" style="margin:28px 0 8px 0; font-size:14px; line-height:22px; color:#222225;">Tautan ini berlaku {{ $menit }} menit dan hanya bisa dipakai sekali.</p>
<p class="teks" style="margin:0 0 24px 0; font-size:14px; line-height:22px; color:#222225;">Jika Anda tidak merasa melakukan ini, abaikan email ini.</p>
<p class="redup" style="margin:0; font-size:12px; line-height:19px; color:#5c5c63;">Jika tombol tidak berfungsi, salin tautan ini:<br>
<a href="{{ $url }}" class="tautan" style="color:#a34a15; word-break:break-all; overflow-wrap:anywhere;">{{ $url }}</a></p>
@if ($tokenCadangan)
<p class="redup" style="margin:16px 0 0 0; font-size:12px; line-height:19px; color:#5c5c63; word-break:break-word;">Cadangan bila tautan tidak bisa dibuka, token reset:<br>
<span style="word-break:break-all; overflow-wrap:anywhere;">{{ $tokenCadangan }}</span></p>
@endif
</td></tr>
<tr><td class="redup" align="center" style="padding:20px 28px 0 28px; font-size:12px; line-height:18px; color:#5c5c63;">{{ $aplikasi }}</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
