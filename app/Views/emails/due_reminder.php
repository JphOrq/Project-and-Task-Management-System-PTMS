<?php
$overdueCount = count(array_filter($items, static fn(array $item): bool => $item['overdue']));
$todayCount = count($items) - $overdueCount;
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PTMS deadline reminder</title>
</head>

<body style="margin:0;padding:0;background:#f4f7fb;color:#1f2937;font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">
        For <?= esc($name) ?> (<?= esc($username) ?>) &middot; <?= $overdueCount ?> overdue &middot; <?= $todayCount ?>
        due today
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fb;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                    style="max-width:620px;table-layout:fixed;text-align:left;background:#fff;border:1px solid #dce5f0;border-radius:14px;">
                    <tr>
                        <td style="padding:26px 5%;background:#173b63;color:#fff;border-radius:13px 13px 0 0;">
                            <div style="font-size:13px;font-weight:bold;letter-spacing:1.5px;color:#bfdbfe;">PTMS
                                &nbsp;/&nbsp; REMINDERS</div>
                            <h1 style="margin:8px 0 0;font-size:24px;line-height:1.25;">Deadline reminder</h1>
                            <p style="margin:10px 0 0;font-size:15px;line-height:1.5;">
                                <strong><?= $overdueCount ?></strong> overdue &nbsp;&middot;&nbsp;
                                <strong><?= $todayCount ?></strong> due today
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 5% 12px;line-height:1.5;overflow-wrap:anywhere;word-break:break-word;">
                            <p style="margin:0 0 6px;font-size:16px;">Hi <strong><?= esc($name) ?></strong>,</p>
                            <p style="margin:0 0 18px;font-size:15px;">Sign in to PTMS as
                                <strong
                                    style="color:#173b63;background:#e0edff;border-radius:5px;padding:2px 6px;"><?= esc($username) ?></strong>
                                to review these deadlines. Select a title to update your progress.
                            </p>
                            <?php foreach ($items as $item): ?>
                                <div
                                    style="margin:0 0 14px;padding:15px 4%;border-radius:10px;background:#eef5ff;border:1px solid #cbdcf5;font-size:14px;">
                                    <span
                                        style="display:inline-block;padding:2px 9px;border-radius:14px;font-weight:bold;font-size:13px;<?= $item['overdue'] ? 'background:#ffe4e6;color:#9f1239;' : 'background:#dbeafe;color:#1e40af;' ?>">
                                        <?= $item['overdue'] ? 'Overdue' : 'Due today' ?>
                                    </span>
                                    <strong
                                        style="display:inline-block;margin-left:5px;color:#173b63;"><?= esc($item['dueDate']) ?></strong>
                                    <h2 style="margin:9px 0 5px;font-size:18px;line-height:1.4;">
                                        <a href="<?= esc($item['url']) ?>"
                                            style="color:#1d4ed8;text-decoration:underline;"><?= esc($item['title']) ?></a>
                                    </h2>
                                    <?php if ($item['project'] !== null): ?>
                                        <p style="margin:0 0 4px;color:#475569;">In <?= esc($item['project']) ?></p>
                                    <?php endif ?>
                                    <p style="margin:0;color:#475569;">
                                        <?= esc($item['kind']) ?> &middot; <?= esc($item['status']) ?>
                                        <?php if ($item['priority'] !== null): ?>
                                            &middot; <?= esc($item['priority']) ?> priority
                                        <?php endif ?>
                                    </p>
                                </div>
                            <?php endforeach ?>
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