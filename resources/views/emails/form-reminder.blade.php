@php
    // Az irodában írt sima szöveg: HTML-ként nem értelmezzük, csak a sortöréseket és a linkeket alakítjuk át.
    $html = nl2br(preg_replace('~(https?://[^\s<]+)~u', '<a href="$1" style="color:#e30613;">$1</a>', e($body)));
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0; padding:24px; background:#f4f7fe; font-family:Arial, Helvetica, sans-serif; color:#1b2559;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; padding:28px 32px; font-size:16px; line-height:1.6;">
        {!! $html !!}
    </div>
</body>
</html>
