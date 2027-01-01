@php($cls = ['selesai' => '', 'hadir' => 'badge-online', 'diperiksa' => 'badge-online', 'tidak_hadir' => 'badge-off'][$reg->status] ?? 'badge-wait')
<span class="badge {{ $cls }}">{{ $reg->status_label }}</span>
