<?php
$listChucNang = $request->getAttribute('listChucNang');
if (!is_array($listChucNang) && !($listChucNang instanceof Traversable)) {
    $listChucNang = [];
}

$items = [];
$children = [];
foreach ($listChucNang as $chucnang) {
    $id = (string) $chucnang->get('maChucNang');
    $parent = (string) $chucnang->get('parent');
    $items[$id] = $chucnang;
    $children[$parent][] = $id;
}

$escapeMenu = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$canView = static function ($item) use ($request) {
    $url = (string) $item->get('url');
    return $url !== '' && $request->checkRole($url);
};
?>

<div id="sidebar-menu" class="main_menu_side hidden-print d-print-none main_menu" role="navigation" aria-label="Menu chính">
    <?php foreach ($children['0'] ?? [] as $sectionId): ?>
        <?php
        $section = $items[$sectionId];
        $visibleParents = [];
        foreach ($children[$sectionId] ?? [] as $parentId) {
            $parent = $items[$parentId];
            $visibleChildren = [];
            foreach ($children[$parentId] ?? [] as $childId) {
                if ($canView($items[$childId])) {
                    $visibleChildren[] = $items[$childId];
                }
            }
            if ($canView($parent) || $visibleChildren) {
                $visibleParents[] = [$parent, $visibleChildren];
            }
        }
        if (!$visibleParents) {
            continue;
        }
        ?>
        <div class="menu_section">
            <h3><?= $escapeMenu($section->get('tenChucNang')) ?></h3>
            <ul class="nav side-menu">
                <?php foreach ($visibleParents as [$parent, $visibleChildren]): ?>
                    <?php
                    $url = (string) $parent->get('url');
                    $name = $escapeMenu($parent->get('tenChucNang'));
                    $logo = trim((string) $parent->get('logo')) ?: 'fa fa-th-large';
                    ?>
                    <li>
                        <?php if ($url !== '' && $canView($parent)): ?>
                            <a href="<?= $escapeMenu(_DEFAULT_URL_ . $url . '/') ?>" title="<?= $name ?>">
                                <i class="menu-icon <?= $escapeMenu($logo) ?>" aria-hidden="true"></i>
                                <span class="menu-label"><?= $name ?></span>
                            </a>
                        <?php else: ?>
                            <a title="<?= $name ?>" role="button" tabindex="0"
                               onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }">
                                <i class="menu-icon <?= $escapeMenu($logo) ?>" aria-hidden="true"></i>
                                <span class="menu-label"><?= $name ?></span>
                                <span class="menu-chevron fa fa-chevron-down" aria-hidden="true"></span>
                            </a>
                            <ul class="nav child_menu">
                                <?php foreach ($visibleChildren as $child): ?>
                                    <li>
                                        <a href="<?= $escapeMenu(_DEFAULT_URL_ . $child->get('url') . '/') ?>" title="<?= $escapeMenu($child->get('tenChucNang')) ?>">
                                            <span class="menu-label"><?= $escapeMenu($child->get('tenChucNang')) ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</div>
