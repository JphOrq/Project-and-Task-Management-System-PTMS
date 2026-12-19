<?php if ($tasks === []): ?>
    <p class="empty">No tasks found.</p>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Task</th>
                    <th scope="col">Status</th>
                    <th scope="col">Priority</th>
                    <th scope="col">Assignee</th>
                    <th scope="col">Date created</th>
                    <th scope="col">Due date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tasks as $task): ?>
                    <tr>
                        <td><a class="item-link"
                                href="<?= esc(site_url('tasks/' . $task['id'])) ?>"><?= esc($task['title']) ?></a><small><?= esc($task['project_title']) ?></small>
                        </td>
                        <td><span
                                class="badge status-<?= esc($task['status']) ?>"><?= esc(\App\Models\TaskModel::STATUSES[$task['status']]) ?></span>
                        </td>
                        <td><?= esc(\App\Models\TaskModel::PRIORITIES[$task['priority']]) ?></td>
                        <td><?= esc($task['assignee_name'] ?? 'Unassigned') ?></td>
                        <td><?= esc(substr($task['created_at'], 0, 10)) ?></td>
                        <td><?= esc($task['due_date'] ?? '—') ?></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>