{{-- $url, $label, optional $tone = 'primary'|'gold' --}}
@php $tone = $tone ?? 'primary'; @endphp
<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 26px;">
    <tr>
        <td align="center"
            style="border-radius:10px; background:{{ $tone === 'gold' ? '#d7ab42' : '#5f2265' }};">
            <a href="{{ $url }}"
                style="display:inline-block; padding:14px 30px; color:{{ $tone === 'gold' ? '#3e1642' : '#ffffff' }}; font-size:15px; font-weight:700; text-decoration:none; border-radius:10px;">
                {{ $label }}
            </a>
        </td>
    </tr>
</table>
