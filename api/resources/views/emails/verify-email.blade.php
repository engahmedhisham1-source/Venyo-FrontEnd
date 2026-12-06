@extends('emails.layout')

@section('title', 'Your Venyo verification code')
@section('kicker', 'Account verification')
@section('preheader', 'Your verification code is ' . $code . '. It expires in 10 minutes.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Confirm your email address',
        'intro' => 'Hi ' . e($user->name ?? 'there') . ', welcome to Venyo. Enter this code to finish setting up your account.',
    ])

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 26px;">
        <tr>
            <td align="center" style="background:#f6f1f8; border:1px dashed #cbb4d1; border-radius:14px; padding:26px 20px;">
                <div style="color:#8a7d8f; font-size:11px; font-weight:700; letter-spacing:1.6px; text-transform:uppercase; margin-bottom:12px;">
                    Verification code
                </div>
                <div style="color:#5f2265; font-size:38px; font-weight:700; letter-spacing:10px; font-family:'Courier New',Courier,monospace;">
                    {{ $code }}
                </div>
            </td>
        </tr>
    </table>

    @include('emails.parts.banner', [
        'tone' => 'warning',
        'title' => 'This code expires in 10 minutes',
        'text' => 'If it runs out, request a new one from the verification page.',
    ])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        If you did not create a Venyo account, you can ignore this email &mdash; nothing will happen.
    </p>
@endsection
