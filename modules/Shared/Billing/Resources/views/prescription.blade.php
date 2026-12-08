{{--
    A bill's prescription photos (PreviewPrescription): one per A4 landscape page, in the order taken, centred and
    sized in mm to fit inside the margins. Nothing else is drawn. Rendered by mPDF, which reads the photos from data URIs.
--}}
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { margin: 0; }
        .photo { text-align: center; }
    </style>
</head>
<body>
@foreach ($photos as $photo)
    @if (! $loop->first)
        <pagebreak />
    @endif
    <div class="photo"><img src="{{ $photo['src'] }}" style="width: {{ $photo['width'] }}mm; height: {{ $photo['height'] }}mm;" alt=""></div>
@endforeach
</body>
</html>
