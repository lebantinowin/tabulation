<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ECCENTRI Choice Award – {{ $certificate->recipient_name }}</title>
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'DejaVu Sans', Arial, sans-serif;
            background: #12366d;
            color: #fff;
        }
        .certificate {
            width: 297mm;
            height: 210mm;
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(circle at 50% 46%, rgba(55, 103, 172, .42) 0, rgba(20, 58, 112, .16) 38%, transparent 65%),
                linear-gradient(135deg, #0d2a55 0%, #173e78 52%, #0b2a56 100%);
            border: 5mm solid #d6ad37;
        }
        .inner-border {
            position: absolute;
            inset: 8mm;
            border: 1px solid rgba(255, 226, 145, .82);
        }
        .accent-frame {
            position: absolute;
            inset: 12mm;
            border: 1px solid rgba(255, 255, 255, .12);
        }
        .corner {
            position: absolute;
            width: 28mm;
            height: 28mm;
        }
        .corner.tl { top: 5mm; left: 5mm; border-top: 2px solid #f1cf62; border-left: 2px solid #f1cf62; }
        .corner.tr { top: 5mm; right: 5mm; border-top: 2px solid #f1cf62; border-right: 2px solid #f1cf62; }
        .corner.bl { bottom: 5mm; left: 5mm; border-bottom: 2px solid #f1cf62; border-left: 2px solid #f1cf62; }
        .corner.br { bottom: 5mm; right: 5mm; border-bottom: 2px solid #f1cf62; border-right: 2px solid #f1cf62; }
        .content {
            position: absolute;
            inset: 15mm 30mm 13mm;
            text-align: center;
        }
        .brand {
            height: 25mm;
            margin: 0 auto 2mm;
            line-height: 25mm;
            font-size: 42pt;
            letter-spacing: 10px;
            font-weight: 900;
            text-transform: uppercase;
        }
        .brand-slash { color: #dce8f7; }
        .award-title {
            margin-top: 1mm;
            font-size: 16pt;
            letter-spacing: 3px;
            font-weight: 600;
            color: #f5f8fc;
        }
        .event-name {
            margin-top: 5mm;
            color: #ffd44d;
            font-size: 16pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .rule {
            width: 180mm;
            height: 1px;
            margin: 4mm auto 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.34), transparent);
        }
        .presented {
            margin-top: 7mm;
            font-size: 10pt;
            letter-spacing: 4px;
            color: #d8e4f4;
            text-transform: uppercase;
        }
        .recipient {
            margin: 4mm auto 1mm;
            max-width: 220mm;
            min-height: 25mm;
            font-family: Georgia, 'Times New Roman', serif;
            font-size: 38pt;
            font-style: italic;
            line-height: 1.12;
            color: #fff;
        }
        .recipient-divider {
            width: 155mm;
            height: 1px;
            margin: 0 auto;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.72), transparent);
        }
        .contestant-number {
            margin-top: 2mm;
            color: #ffd44d;
            font-size: 9.5pt;
            font-weight: 800;
            letter-spacing: 2px;
        }
        .description {
            width: 188mm;
            margin: 5mm auto 0;
            color: #edf4ff;
            font-size: 9.5pt;
            line-height: 1.55;
        }
        .signature-area {
            position: absolute;
            left: 50%;
            bottom: 17mm;
            width: 72mm;
            transform: translateX(-50%);
            text-align: center;
        }
        .signature-name {
            font-family: Georgia, 'Times New Roman', serif;
            font-size: 18pt;
            font-style: italic;
            line-height: 1;
            color: #dbe7f7;
            border-bottom: 1px solid rgba(255,255,255,.7);
            padding-bottom: 2mm;
        }
        .signature-title { margin-top: 2mm; font-size: 8.5pt; font-weight: 800; letter-spacing: 1px; }
        .certificate-meta {
            position: absolute;
            left: 18mm;
            bottom: 8mm;
            color: #dbe7f7;
            font-size: 7.5pt;
        }
        .powered {
            position: absolute;
            right: 18mm;
            bottom: 8mm;
            color: #dbe7f7;
            font-size: 7.5pt;
            letter-spacing: .5px;
        }
    </style>
</head>
<body>
    <div class="certificate">
        <div class="inner-border"></div>
        <div class="accent-frame"></div>
        <div class="corner tl"></div><div class="corner tr"></div>
        <div class="corner bl"></div><div class="corner br"></div>

        <div class="content">
            <div class="brand">ECCENTRI</div>
            <div class="award-title">CHOICE AWARD</div>
            <div class="event-name">{{ $event->name }}</div>
            <div class="rule"></div>

            <div class="presented">Proudly Presented To</div>
            <div class="recipient">{{ $certificate->recipient_name }}</div>
            <div class="recipient-divider"></div>

            @if($certificate->contestant)
                <div class="contestant-number">CONTESTANT #{{ $certificate->contestant->number }}</div>
            @endif

            <div class="description">
                This certificate is proudly presented in recognition of outstanding performance,
                excellence, and inspiring impact.
                @if($event->date)
                    Presented on {{ \Illuminate\Support\Carbon::parse($event->date)->format('F d, Y') }}.
                @endif
            </div>

            <div class="signature-area">
                <div class="signature-name">ECCENTRI Team</div>
                <div class="signature-title">ECCENTRI, INC.</div>
            </div>
        </div>

        <div class="certificate-meta">ECCENTRI CHOICE AWARD · CERTIFICATE OF RECOGNITION</div>
        <div class="powered">Powered by ECCENTRI, Inc.</div>
    </div>
</body>
</html>
