@extends('emails.layout')

@section('title', 'Your Venyo password reset code')
@section('kicker', 'Password reset')
@section('preheader', 'Your password reset code is ' . $code . '. It expires in 10 minutes.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Reset your password',
        'intro' => 'Hi ' . e($user->name ?? 'there') . ', we received a request to reset your Venyo password. Use the code below to set a new one.',
    ])

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 26px;">
        <tr>
            <td align="center" style="background:#f6f1f8; border:1px dashed #cbb4d1; border-radius:14px; padding:26px 20px;">
                <div style="color:#8a7d8f; font-size:11px; font-weight:700; letter-spacing:1.6px; text-transform:uppercase; margin-bottom:12px;">
                    Reset code
                </div>
                <div style="color:#5f2265; font-size:38px; font-weight:700; letter-spacing:10px; font-family:'Courier New',Courier,monospace;">
                    {{ $code }}
                </div>
            </td>
        </tr>
    </table>

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => 'Did not ask for this?',
        'text' => 'Ignore this email and your password stays as it is. If you keep getting these, contact support so we can secure your account.',
    ])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        For your security, never share this code with anyone &mdash; including someone claiming to be from Venyo.
    </p>
@endsection
