{{-- $rows: ['Label' => 'value', ...]  optional $caption --}}
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
    style="margin:0 0 26px; background:#faf7fb; border:1px solid #efe8f1; border-radius:12px;">
    @isset($caption)
        <tr>
            <td colspan="2" style="padding:14px 20px 0; color:#8a7d8f; font-size:11px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase;">
                {{ $caption }}
            </td>
        </tr>
    @endisset
    @foreach($rows as $label => $value)
        @continue($value === null || $value === '')
        <tr>
            <td style="padding:11px 20px; color:#8a7d8f; font-size:13px; vertical-align:top; white-space:nowrap; {{ $loop->first && !isset($caption) ? 'padding-top:16px;' : '' }} {{ $loop->last ? 'padding-bottom:16px;' : '' }}">
                {{ $label }}
            </td>
            <td style="padding:11px 20px; color:#2d1432; font-size:14px; font-weight:600; text-align:right; vertical-align:top; {{ $loop->first && !isset($caption) ? 'padding-top:16px;' : '' }} {{ $loop->last ? 'padding-bottom:16px;' : '' }}">
                {!! $value !!}
            </td>
        </tr>
    @endforeach
</table>
