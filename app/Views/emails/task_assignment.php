<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New task assignment</title>
</head>

<body style="margin:0;padding:0;background:#f4f7fb;color:#1f2937;font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">
        For <?= esc($assigneeName) ?> (<?= esc($username) ?>) &middot; <?= esc($title) ?> &middot; <?= esc($priority) ?>
        priority &middot; <?= esc($dueDate) ?>
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fb;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                    style="max-width:620px;table-layout:fixed;text-align:left;background:#fff;border:1px solid #dce5f0;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td style="padding:26px 5%;background:#173b63;color:#fff;border-radius:13px 13px 0 0;">
                            <div style="font-size:13px;font-weight:bold;letter-spacing:1.5px;color:#bfdbfe;">PTMS
                                &nbsp;/&nbsp; TASKS</div>
                            <h1 style="margin:8px 0 0;font-size:24px;line-height:1.25;">New task assignment</h1>
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="padding:28px 5%;font-size:16px;line-height:1.55;overflow-wrap:anywhere;word-break:break-word;">
                            <p style="margin:0 0 8px;">Hi <strong><?= esc($assigneeName) ?></strong>,</p>
                            <p style="margin:0 0 20px;"><strong><?= esc($assignedBy) ?></strong> assigned you a task in
                                <strong><?= esc($projectTitle) ?></strong>. Sign in to PTMS as
                                <strong style="color:#173b63;background:#e0edff;border-radius:5px;padding:2px 6px;"><?= esc($username) ?></strong>
                                to view it.</p>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                                style="table-layout:fixed;background:#eef5ff;border:1px solid #cbdcf5;border-radius:10px;">
                                <tr>
                                    <td style="padding:18px 5%;">
                                        <h2
                                            style="margin:0 0 12px;padding-bottom:14px;border-bottom:1px solid #cbdcf5;color:#173b63;font-size:20px;line-height:1.35;overflow-wrap:anywhere;word-break:break-word;">
                                            <?= esc($title) ?>
                                        </h2>
                                        <table width="100%" cellspacing="0" cellpadding="0"
                                            style="font-size:14px;line-height:1.5;">
                                            <tr>
                                                <th scope="row" align="left"
                                                    style="width:42%;padding:5px 0;color:#475569;font-weight:normal;">
                                                    Priority</th>
                                                <td align="right" style="padding:5px 0;">
                                                    <span
                                                        style="display:inline-block;padding:2px 10px;border-radius:16px;font-weight:bold;<?= $highPriority ? 'background:#ffe4e6;color:#9f1239;' : 'background:#dbeafe;color:#1e40af;' ?>">
                                                        <?= esc($priority) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row" align="left"
                                                    style="padding:5px 0;color:#475569;font-weight:normal;">Due date
                                                </th>
                                                <td align="right" style="padding:5px 0;font-weight:bold;">
                                                    <?= esc($dueDate) ?></td>
                                            </tr>
                                            <tr>
                                                <th scope="row" align="left"
                                                    style="padding:5px 0;color:#475569;font-weight:normal;">Status</th>
                                                <td align="right" style="padding:5px 0;font-weight:bold;">
                                                    <?= esc($status) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0 0;">
                                <tr>
                                    <td bgcolor="#1d4ed8" style="border-radius:8px;mso-padding-alt:13px 22px;">
                                        <a href="<?= esc($url) ?>"
                                            style="display:inline-block;padding:13px 22px;color:#fff;font-size:15px;line-height:20px;font-weight:bold;text-decoration:none;">
                                            View task in PTMS &nbsp;&rarr;
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:16px 0 0;color:#526079;font-size:13px;">Or copy this link into your
                                browser:<br>
                                <a href="<?= esc($url) ?>"
                                    style="color:#1d4ed8;word-break:break-all;"><?= esc($url) ?></a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="padding:18px 5%;background:#f8fafc;border-top:1px solid #e5e7eb;border-radius:0 0 13px 13px;color:#526079;font-size:12px;line-height:1.6;">
                            This is an automated email from PTMS. Please do not reply.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
