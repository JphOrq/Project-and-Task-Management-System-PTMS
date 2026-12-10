<form class="filters" method="get" action="<?= esc(site_url($path)) ?>">
    <label class="search">Search<input type="search" name="q" value="<?= esc($query) ?>" maxlength="100"
            placeholder="<?= esc($placeholder ?? 'Search records') ?>"></label>
    <?php foreach ($selects ?? [] as $name => [$label, $options, $selected]): ?>
        <label><?= esc($label) ?>
            <select name="<?= esc($name) ?>">
                <option value="">All</option>
                <?php foreach ($options as $value => $text): ?>
                    <option value="<?= esc($value) ?>" <?= $value === $selected ? ' selected' : '' ?>><?= esc($text) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endforeach ?>
    <button class="button" type="submit">Apply filters</button>
    <a class="button button-quiet" href="<?= esc(site_url($path)) ?>">Clear</a>
</form>