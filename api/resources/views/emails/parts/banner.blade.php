{{-- $tone: success|warning|danger|info ; $title ; optional $text --}}
@php
    $palette = [
        'success' => ['bg' => '#e9f6ee', 'border' => '#bfe3ce', 'ink' => '#1c6b40'],
        'warning' => ['bg' => '#fdf5e3', 'border' => '#eddcae', 'ink' => '#8a6410'],
        'danger'  => ['bg' => '#fdecec', 'border' => '#f2cccc', 'ink' => '#9c2a2a'],
        'info'    => ['bg' => '#f3ecf5', 'border' => '#e0cfe4', 'ink' => '#5f2265'],
    ];
    $c = $palette[$tone ?? 'info'] ?? $palette['info'];
@endphp
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
    style="margin:0 0 26px; background:{{ $c['bg'] }}; border:1px solid {{ $c['border'] }}; border-radius:12px;">
    <tr>
        <td style="padding:16px 20px;">
            <div style="color:{{ $c['ink'] }}; font-size:15px; font-weight:700; line-height:1.5;">{{ $title }}</div>
            @isset($text)
                <div style="margin-top:6px; color:{{ $c['ink'] }}; font-size:13.5px; line-height:1.65; opacity:.9;">{!! $text !!}</div>
            @endisset
        </td>
    </tr>
</table>
