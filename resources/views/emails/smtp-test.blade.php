<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Mitlance SMTP Diagnostics</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background:#f8fafc; color:#0f172a; padding:24px;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:28px;">
        <h2 style="margin:0 0 8px; color:#0284c7;">Mitlance SMTP Service Verified</h2>
        <p style="margin:0 0 18px; color:#475569; font-size:14px;">
            This diagnostic message confirms your dynamic platform mail transport is configured and delivering properly.
        </p>
        <table style="width:100%; border-collapse:collapse; font-size:13px; background:#f8fafc; border-radius:10px;">
            <tr>
                <td style="padding:10px 14px; color:#64748b; border-bottom:1px solid #e2e8f0;">Transport</td>
                <td style="padding:10px 14px; font-weight:600; border-bottom:1px solid #e2e8f0;">{{ $driver }}</td>
            </tr>
            <tr>
                <td style="padding:10px 14px; color:#64748b; border-bottom:1px solid #e2e8f0;">SMTP Endpoint</td>
                <td style="padding:10px 14px; font-weight:600; border-bottom:1px solid #e2e8f0;">{{ $host }}:{{ $port }} ({{ strtoupper($encryption) }})</td>
            </tr>
            <tr>
                <td style="padding:10px 14px; color:#64748b; border-bottom:1px solid #e2e8f0;">Triggered By</td>
                <td style="padding:10px 14px; font-weight:600; border-bottom:1px solid #e2e8f0;">{{ $triggeredBy }}</td>
            </tr>
            <tr>
                <td style="padding:10px 14px; color:#64748b;">Timestamp (UTC)</td>
                <td style="padding:10px 14px; font-weight:600;">{{ $sentAt }}</td>
            </tr>
        </table>
    </div>
</body>
</html>
