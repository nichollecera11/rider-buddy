<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Rider Buddy Verification Code</title>
</head>
<body style="margin:0;padding:24px;background-color:#F5F5F8;font-family:Arial,Helvetica,sans-serif;color:#1D192B;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;margin:0 auto;background:#FFFFFF;border-radius:16px;border:1px solid #E6E3EC;overflow:hidden;">
        <tr>
            <td style="background:#1A1525;padding:24px;text-align:center;">
                <h1 style="margin:0;font-size:22px;color:#C8F438;letter-spacing:-0.4px;">Rider Buddy</h1>
                <p style="margin:6px 0 0;font-size:12px;color:#CFC7D8;">Kasama Mo sa Bawat Biyahe.</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 24px;">
                <p style="margin:0 0 12px;font-size:15px;font-weight:bold;color:#1D192B;">
                    {{ $purpose === 'reset_password' ? 'Reset your Rider Buddy password' : 'Verify your email address' }}
                </p>
                <p style="margin:0 0 20px;font-size:14px;line-height:21px;color:#5A5568;">
                    @if($purpose === 'reset_password')
                        Enter the 6-digit reset code below in the Rider Buddy app to create a new password:
                    @else
                        Enter the 6-digit verification code below in the Rider Buddy app to complete your account setup:
                    @endif
                </p>
                <p style="margin:0 0 12px;font-size:15px;font-weight:bold;color:#1D192B;">
                    Verify your email address
                </p>
                <p style="margin:0 0 20px;font-size:14px;line-height:21px;color:#5A5568;">
                    Enter the 6-digit verification code below in the Rider Buddy app to complete your account setup:
                </p>

                <div style="background:#F4F2F8;border:1px dashed #6B4EFF;border-radius:12px;padding:18px;text-align:center;margin-bottom:20px;">
                    <span style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#1A1525;">{{ $otp }}</span>
                </div>

                <p style="margin:0;font-size:12px;line-height:18px;color:#7B758B;">
                    This code expires in <strong>{{ $ttlMinutes }} minutes</strong>. If you did not request this code, you can safely ignore this email.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>