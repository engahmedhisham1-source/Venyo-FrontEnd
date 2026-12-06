{{-- $title, optional $intro --}}
<h1 style="margin:0 0 14px; color:#2d1432; font-size:23px; font-weight:700; line-height:1.35;">{{ $title }}</h1>
@isset($intro)
    <p style="margin:0 0 26px; color:#5d5262; font-size:15px; line-height:1.75;">{!! $intro !!}</p>
@endisset
