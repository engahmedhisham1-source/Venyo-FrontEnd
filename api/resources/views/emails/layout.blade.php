{{--
    Shared Venyo email shell. Every transactional email extends this so the
    brand, spacing and footer stay identical across the whole platform.

    Sections a child template can fill:
      @section('title')     browser/preview title
      @section('preheader') the grey line inboxes show next to the subject
      @section('content')   the body, built from the partials in emails/parts
--}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <title>@yield('title', 'Venyo')</title>
</head>

<body
    style="margin:0; padding:0; width:100%; background-color:#f4f2f6; font-family:'Segoe UI',Tahoma,Geneva,Verdana,Arial,sans-serif; -webkit-font-smoothing:antialiased;">

    {{-- Preheader: shown by the inbox next to the subject, hidden in the body --}}
    <div style="display:none; font-size:1px; color:#f4f2f6; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden;">
        @yield('preheader', 'A message from Venyo')
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
        style="background-color:#f4f2f6; padding:32px 16px;">
        <tr>
            <td align="center">

                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"
                    style="width:100%; max-width:600px; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 8px 32px rgba(45,20,50,0.08);">

                    {{-- Header --}}
                    <tr>
                        <td style="background:#5f2265; padding:32px 40px; text-align:center;">
                            <div style="font-size:30px; font-weight:700; color:#ffffff; letter-spacing:6px; text-transform:uppercase;">
                                Venyo
                            </div>
                            <div style="height:3px; width:48px; background:#d7ab42; margin:12px auto 0;"></div>
                            <div style="margin-top:12px; color:#e6d3ea; font-size:12px; letter-spacing:1.6px; text-transform:uppercase;">
                                @yield('kicker', 'Smart Dining Platform')
                            </div>
                        </td>
                    </tr>

                    {{-- Body --}}
                    <tr>
                        <td style="padding:40px;">
                            @yield('content')
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="background:#faf7fb; padding:28px 40px; border-top:1px solid #efe8f1;">
                            <p style="margin:0 0 10px; color:#6b5c70; font-size:13px; line-height:1.7; text-align:center;">
                                Need a hand? Reply to this email or write to
                                <a href="mailto:support@venyo.site" style="color:#5f2265; text-decoration:none; font-weight:600;">support@venyo.site</a><br>
                                Hotline <a href="tel:+201201165556" style="color:#5f2265; text-decoration:none;">01201165556</a>
                            </p>
                            <p style="margin:0 0 10px; text-align:center;">
                                <a href="{{ $frontendUrl ?? config('app.frontend_url') }}/customer/index.html" style="color:#8a7d8f; font-size:12px; text-decoration:none;">Home</a>
                                <span style="color:#d8cddb; font-size:12px;">&nbsp;&middot;&nbsp;</span>
                                <a href="{{ $frontendUrl ?? config('app.frontend_url') }}/customer/terms.html" style="color:#8a7d8f; font-size:12px; text-decoration:none;">Terms</a>
                                <span style="color:#d8cddb; font-size:12px;">&nbsp;&middot;&nbsp;</span>
                                <a href="{{ $frontendUrl ?? config('app.frontend_url') }}/customer/privacy.html" style="color:#8a7d8f; font-size:12px; text-decoration:none;">Privacy</a>
                            </p>
                            <p style="margin:0; color:#a4989a; font-size:11px; line-height:1.6; text-align:center;">
                                &copy; {{ date('Y') }} Venyo. This is an automated message about your Venyo account.
                            </p>
                        </td>
                    </tr>

                </table>

            </td>
        </tr>
    </table>

</body>

</html>
