<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Task completed</title>
</head>

<body style="margin:0;padding:0;background:#f4f7fb;color:#1f2937;font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">
        For <?= esc($name) ?> (<?= esc($username) ?>) &middot; <?= esc($title) ?> is ready for review.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fb;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                    style="max-width:620px;table-layout:fixed;text-align:left;background:#fff;border:1px solid #dce5f0;border-radius:14px;">
                    <tr>
                        <td bgcolor="#173b63"
                            style="padding:26px 5%;background-image:linear-gradient(115deg,#173b63,#10585d);color:#fff;border-radius:13px 13px 0 0;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color:#fff;">
                                        <div
                                            style="font-size:13px;font-weight:bold;letter-spacing:1.5px;color:#b4f3e2;">
                                            PTMS &nbsp;/&nbsp; TASKS</div>
                                        <h1 style="margin:8px 0 0;font-size:24px;line-height:1.25;">Task completed</h1>
                                    </td>
                                    <td align="right" width="56" aria-hidden="true">
                                        <div
                                            style="width:48px;line-height:48px;border-radius:50%;background:#99f6d9;color:#07534d;text-align:center;font-size:28px;font-weight:bold;">
                                            &#10003;</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="padding:26px 5%;font-size:16px;line-height:1.55;overflow-wrap:anywhere;word-break:break-word;">
                            <p style="margin:0 0 8px;">Hi <strong><?= esc($name) ?></strong>,</p>
                            <p style="margin:0 0 20px;">
                                Sign in to PTMS as
                                <strong
                                    style="color:#173b63;background:#e0edff;border-radius:5px;padding:2px 6px;"><?= esc($username) ?></strong>
                                to review this task.
                            </p>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                                style="table-layout:fixed;background:#f0fdfa;border:1px solid #b9e6df;border-radius:10px;">
                                <tr>
                                    <td style="padding:18px 5%;overflow-wrap:anywhere;word-break:break-word;">
                                        <div
                                            style="color:#0f7068;font-size:12px;font-weight:bold;letter-spacing:1.2px;">
                                            TASK #<?= esc($taskId) ?></div>
                                        <h2 style="margin:5px 0 0;color:#173b63;font-size:20px;line-height:1.35;">
                                            <?= esc($title) ?>
                                        </h2>
                                        <?php if ($projectTitle !== null || $completedBy !== null): ?>
                                            <table width="100%" cellspacing="0" cellpadding="0"
                                                style="margin-top:14px;border-top:1px solid #b9e6df;table-layout:fixed;font-size:14px;line-height:1.5;">
                                                <?php if ($projectTitle !== null): ?>
                                                    <tr>
                                                        <th scope="row" align="left"
                                                            style="width:38%;padding:10px 6px 0 0;color:#475569;font-weight:normal;">
                                                            Project</th>
                                                        <td align="right" style="padding-top:10px;font-weight:bold;">
                                                            <?= esc($projectTitle) ?>
                                                        </td>
                                                    </tr>
                                                <?php endif ?>
                                                <?php if ($completedBy !== null): ?>
                                                    <tr>
                                                        <th scope="row" align="left"
                                                            style="width:38%;padding:10px 6px 0 0;color:#475569;font-weight:normal;">
                                                            Marked done by</th>
                                                        <td align="right" style="padding-top:10px;font-weight:bold;">
                                                            <?= esc($completedBy) ?>
                                                        </td>
                                                    </tr>
                                                <?php endif ?>
                                            </table>
                                        <?php endif ?>
                                    </td>
                                </tr>
                            </table>
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:22px 0 0;">
                                <tr>
                                    <td bgcolor="#1d4ed8" style="border-radius:8px;mso-padding-alt:13px 22px;">
                                        <a href="<?= esc($url) ?>"
                                            style="display:inline-block;padding:13px 22px;color:#fff;font-size:15px;line-height:20px;font-weight:bold;text-decoration:none;">Review
                                            task &nbsp;&rarr;</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:16px 0 0;color:#526079;font-size:13px;">
                                Or copy this link into your browser<br>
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