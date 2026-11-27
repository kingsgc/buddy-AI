<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$vendor = current_vendor(true) ?? $vendor;
$platformName = setting('platform_name', 'Buddy');
$vendorId = (int) $vendor['id'];

/* ---------------------------------------------------------------------------
 |  Actions
 | ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_product') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $priceRaw = str_replace([',', '₦', ' '], '', (string) ($_POST['price'] ?? ''));
        $stock = (int) ($_POST['stock'] ?? 0);
        $category = trim((string) ($_POST['category'] ?? '')) ?: 'General';
        $imageUrl = trim((string) ($_POST['image_url'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
            $errors[] = 'Product name must be 2–200 characters.';
        }
        if (!is_numeric($priceRaw) || (float) $priceRaw <= 0) {
            $errors[] = 'Enter a price greater than zero.';
        }
        if ($stock < 0 || $stock > 1000000) {
            $errors[] = 'Stock must be between 0 and 1,000,000.';
        }
        if (mb_strlen($category) > 80) {
            $errors[] = 'Category is too long.';
        }
        if ($imageUrl !== '' && (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $imageUrl))) {
            $errors[] = 'Image URL must start with http:// or https://.';
        }
        if (mb_strlen($imageUrl) > 600) {
            $errors[] = 'Image URL is too long.';
        }
        if (mb_strlen($description) > 2000) {
            $errors[] = 'Description must be under 2,000 characters.';
        }

        $limit = vendor_product_limit($vendor);
        if ($limit > 0 && vendor_product_count($vendorId) >= $limit) {
            $errors[] = 'Your free plan supports ' . $limit . ' products. Upgrade to Premium AI for unlimited listings.';
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(app_url('user/products.php'));
        }

        $stmt = db()->prepare(
            'INSERT INTO products (vendor_id, name, price, stock, category, image_url, description, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([
            $vendorId,
            $name,
            round((float) $priceRaw, 2),
            $stock,
            mb_substr($category, 0, 80),
            $imageUrl !== '' ? $imageUrl : null,
            $description !== '' ? $description : null,
        ]);

        flash('success', '“' . $name . '” added to your catalogue.');
        redirect(app_url('user/products.php'));
    }

    if ($action === 'edit_product') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $priceRaw = str_replace([',', '₦', ' '], '', (string) ($_POST['price'] ?? ''));
        $stock = (int) ($_POST['stock'] ?? 0);
        $category = trim((string) ($_POST['category'] ?? '')) ?: 'General';
        $imageUrl = trim((string) ($_POST['image_url'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];
        if ($productId <= 0) {
            $errors[] = 'Invalid product.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
            $errors[] = 'Product name must be 2–200 characters.';
        }
        if (!is_numeric($priceRaw) || (float) $priceRaw <= 0) {
            $errors[] = 'Enter a valid price greater than zero.';
        }
        if ($stock < 0 || $stock > 1000000) {
            $errors[] = 'Stock must be between 0 and 1,000,000.';
        }
        if ($imageUrl !== '' && (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $imageUrl))) {
            $errors[] = 'Image URL must start with http:// or https://.';
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(app_url('user/products.php'));
        }

        $stmt = db()->prepare(
            'UPDATE products
             SET name = ?, price = ?, stock = ?, category = ?, image_url = ?, description = ?, is_active = ?
             WHERE id = ? AND vendor_id = ?'
        );
        $stmt->execute([
            $name,
            round((float) $priceRaw, 2),
            $stock,
            mb_substr($category, 0, 80),
            $imageUrl !== '' ? $imageUrl : null,
            $description !== '' ? $description : null,
            $isActive,
            $productId,
            $vendorId,
        ]);

        flash('success', '“' . $name . '” updated successfully.');
        redirect(app_url('user/products.php'));
    }

    if ($action === 'toggle_active') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $stmt = db()->prepare(
            'UPDATE products SET is_active = IF(COALESCE(is_active, 1) = 1, 0, 1) WHERE id = ? AND vendor_id = ?'
        );
        $stmt->execute([$productId, $vendorId]);

        flash('success', 'Product visibility updated.');
        redirect(app_url('user/products.php'));
    }

    if ($action === 'delete_product') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $stmt = db()->prepare('DELETE FROM products WHERE id = ? AND vendor_id = ?');
        $stmt->execute([$productId, $vendorId]);

        if ($stmt->rowCount() > 0) {
            flash('success', 'Product removed.');
        } else {
            flash('error', 'That product no longer exists.');
        }
        redirect(app_url('user/products.php'));
    }

    redirect(app_url('user/products.php'));
}

/* ---------------------------------------------------------------------------
 |  Data: Query products
 | ------------------------------------------------------------------------- */
$search = trim((string) ($_GET['q'] ?? ''));
$filterCategory = trim((string) ($_GET['cat'] ?? ''));

$entitlement = vendor_entitlement($vendor);
$productCount = vendor_product_count($vendorId);
$limit = vendor_product_limit($vendor);

$where = ['vendor_id = ?'];
$params = [$vendorId];

if ($search !== '') {
    $where[] = '(name LIKE ? OR description LIKE ? OR category LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

if ($filterCategory !== '') {
    $where[] = 'category = ?';
    $params[] = $filterCategory;
}

$whereSql = implode(' AND ', $where);
$stmt = db()->prepare("SELECT * FROM products WHERE $whereSql ORDER BY created_at DESC");
$stmt->execute($params);
$products = $stmt->fetchAll();

$catStmt = db()->prepare('SELECT DISTINCT category FROM products WHERE vendor_id = ? AND category <> \'\' ORDER BY category LIMIT 20');
$catStmt->execute([$vendorId]);
$vendorCats = $catStmt->fetchAll(PDO::FETCH_COLUMN);

$area = 'user';
$active = 'products';
$pageTitle = 'Products — ' . $vendor['store_name'];
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Inventory</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Products</h1>
            <p class="mt-1.5 text-sm text-slate-500">
                <?= $productCount ?> product<?= $productCount === 1 ? '' : 's' ?> in your catalogue
                · <?= $limit > 0 ? $productCount . ' of ' . $limit . ' free slots used' : 'Unlimited listings' ?>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <span class="chip <?= $limit > 0 && $productCount >= $limit ? 'border-amber-300 bg-amber-50 text-amber-800' : '' ?>">
                <?= $limit > 0 ? $productCount . ' / ' . $limit . ' slots' : 'Unlimited Tier' ?>
            </span>
            <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary text-xs">
                <?= svg_icon('external', 'h-4 w-4') ?> View Store
            </a>
        </div>
    </div>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[360px_1fr]">
        <!-- Add Product Panel -->
        <section class="panel p-6">
            <div class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700">
                    <?= svg_icon('plus', 'h-4 w-4') ?>
                </span>
                <h2 class="font-display text-base font-bold text-gray-900">Add New Product</h2>
            </div>

            <?php if ($limit > 0 && $productCount >= $limit): ?>
                <div class="mt-5 rounded-xl border border-brand-200 bg-brand-50 p-4">
                    <p class="text-sm font-bold text-brand-800">Free limit reached</p>
                    <p class="mt-1 text-xs leading-relaxed text-brand-700">
                        You’ve listed <?= $limit ?> items on the Starter plan. Upgrade to Premium AI for unlimited inventory.
                    </p>
                    <a href="<?= e(app_url('user/subscription.php')) ?>" class="btn-primary mt-4 w-full justify-center text-xs">
                        <?= svg_icon('bolt', 'h-4 w-4') ?> Upgrade for <?= e(naira(subscription_price())) ?>/mo
                    </a>
                </div>
            <?php else: ?>
                <form method="post" class="mt-5 space-y-3.5">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_product">

                    <div>
                        <label for="name" class="label">Product Name</label>
                        <input id="name" name="name" type="text" required maxlength="200" placeholder="Ankara Tote Bag — Olive" class="field">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="price" class="label">Price (₦)</label>
                            <input id="price" name="price" type="text" inputmode="decimal" required placeholder="18500" class="field">
                        </div>
                        <div>
                            <label for="stock" class="label">Stock Units</label>
                            <input id="stock" name="stock" type="number" min="0" max="1000000" required value="10" class="field">
                        </div>
                    </div>

                    <div>
                        <label for="category" class="label">Category</label>
                        <input id="category" name="category" type="text" maxlength="80" list="category-list" placeholder="Bags & Accessories" class="field">
                        <datalist id="category-list">
                            <?php foreach ($vendorCats as $cat): ?>
                                <option value="<?= e((string) $cat) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div>
                        <label for="image_url" class="label">Image URL (Optional)</label>
                        <input id="image_url" name="image_url" type="url" maxlength="600" placeholder="https://images.example.com/item.jpg" class="field">
                    </div>

                    <div>
                        <label for="description" class="label">Description &amp; Specs</label>
                        <textarea id="description" name="description" rows="3" maxlength="2000" placeholder="Handcrafted with genuine leather trim. Dimensions: 40cm x 30cm…" class="field resize-none"></textarea>
                    </div>

                    <button type="submit" class="btn-primary w-full justify-center py-2.5">
                        <?= svg_icon('plus', 'h-4 w-4') ?> Publish to Store
                    </button>
                    <p class="text-center text-[11px] text-slate-500">
                        <?= $limit > 0 ? ($limit - $productCount) . ' of ' . $limit . ' free slots remaining' : 'Unlimited inventory enabled' ?>
                    </p>
                </form>
            <?php endif; ?>
        </section>

        <!-- Catalogue Table & Filters -->
        <section class="panel overflow-hidden">
            <div class="border-b border-gray-100 p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Catalogue Management</h2>
                        <p class="text-xs text-slate-500">Edit prices, adjust stock, or toggle item visibility</p>
                    </div>
                </div>

                <!-- Search & Category Filters -->
                <form method="get" action="<?= e(app_url('user/products.php')) ?>" class="mt-4 flex flex-wrap items-center gap-2">
                    <div class="relative min-w-[160px] flex-1">
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                            <?= svg_icon('search', 'h-4 w-4') ?>
                        </span>
                        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search catalogue…" class="field !py-1.5 !pl-9 text-xs">
                    </div>

                    <?php if ($vendorCats !== []): ?>
                        <select name="cat" class="field !w-auto !py-1.5 text-xs">
                            <option value="">All Categories</option>
                            <?php foreach ($vendorCats as $c): ?>
                                <option value="<?= e((string) $c) ?>" <?= $filterCategory === $c ? 'selected' : '' ?>><?= e((string) $c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <button type="submit" class="btn-secondary !py-1.5 text-xs">Filter</button>
                    <?php if ($search !== '' || $filterCategory !== ''): ?>
                        <a href="<?= e(app_url('user/products.php')) ?>" class="btn-ghost !py-1.5 text-xs text-red-600">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($products === []): ?>
                <div class="px-5 py-16 text-center">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-xl bg-gray-100 text-slate-400">
                        <?= svg_icon('box', 'h-5 w-5') ?>
                    </span>
                    <p class="mt-3 text-sm font-semibold text-gray-900">No products match your criteria</p>
                    <p class="mt-1 text-xs text-slate-500">Use the form on the left to add items to your catalogue.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-[10px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Product</th>
                                <th class="px-4 py-3 font-semibold">Price</th>
                                <th class="px-4 py-3 font-semibold">Stock</th>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($products as $product): ?>
                                <?php
                                $stock = (int) $product['stock'];
                                $isActive = (int) ($product['is_active'] ?? 1) === 1;
                                $jsonPayload = htmlspecialchars(json_encode([
                                    'id'          => (int) $product['id'],
                                    'name'        => (string) $product['name'],
                                    'price'       => (float) $product['price'],
                                    'stock'       => (int) $product['stock'],
                                    'category'    => (string) ($product['category'] ?? 'General'),
                                    'image_url'   => (string) ($product['image_url'] ?? ''),
                                    'description' => (string) ($product['description'] ?? ''),
                                    'is_active'   => $isActive,
                                ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr class="table-row">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <?php if (!empty($product['image_url'])): ?>
                                                <img src="<?= e((string) $product['image_url']) ?>" alt="" class="h-10 w-10 shrink-0 rounded-lg border border-gray-200 object-cover" loading="lazy"
                                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                                <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-xs font-bold text-brand-700">
                                                    <?= e(initials((string) $product['name'])) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-xs font-bold text-brand-700">
                                                    <?= e(initials((string) $product['name'])) ?>
                                                </span>
                                            <?php endif; ?>
                                            <div class="min-w-0">
                                                <p class="max-w-[200px] truncate font-semibold text-gray-900"><?= e((string) $product['name']) ?></p>
                                                <p class="text-[11px] text-slate-500"><?= e((string) ($product['category'] ?: 'General')) ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 font-mono text-xs font-semibold text-gray-900">
                                        <?= e(naira((float) $product['price'])) ?>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <?php if ($stock <= 0): ?>
                                            <span class="rounded-full border border-red-200 bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-600">Sold out</span>
                                        <?php elseif ($stock <= 5): ?>
                                            <span class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700"><?= $stock ?> left</span>
                                        <?php else: ?>
                                            <span class="rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 text-[10px] font-medium text-slate-600"><?= $stock ?> in stock</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <form method="post" class="inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_active">
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <button type="submit" class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-bold transition <?= $isActive ? 'border-brand-200 bg-brand-50 text-brand-700 hover:bg-brand-100' : 'border-gray-200 bg-gray-100 text-slate-400 hover:bg-gray-200' ?>" title="Click to toggle visibility">
                                                <span class="h-1.5 w-1.5 rounded-full <?= $isActive ? 'bg-brand-500' : 'bg-slate-400' ?>"></span>
                                                <?= $isActive ? 'Active' : 'Hidden' ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="px-4 py-3.5 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <!-- Edit button -->
                                            <button type="button"
                                                    onclick="openEditModal(<?= $jsonPayload ?>)"
                                                    class="rounded-lg border border-gray-200 p-1.5 text-slate-600 transition hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700"
                                                    title="Edit product">
                                                <?= svg_icon('pencil', 'h-4 w-4') ?>
                                            </button>

                                            <!-- Delete button -->
                                            <form method="post" onsubmit="return confirm('Delete this product permanently?');" class="inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_product">
                                                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                                <button type="submit" class="rounded-lg border border-gray-200 p-1.5 text-slate-400 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600" title="Delete product">
                                                    <?= svg_icon('trash', 'h-4 w-4') ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Edit Product Modal Dialog -->
    <div id="edit-modal" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-gray-900/40 backdrop-blur-sm" onclick="closeEditModal()"></div>
        <div class="absolute left-1/2 top-1/2 w-[92%] max-w-lg -translate-x-1/2 -translate-y-1/2 rounded-2xl bg-white p-6 shadow-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div class="flex items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-brand-50 text-brand-700">
                        <?= svg_icon('pencil', 'h-4 w-4') ?>
                    </span>
                    <h3 class="font-display text-base font-bold text-gray-900">Edit Product</h3>
                </div>
                <button type="button" onclick="closeEditModal()" class="text-slate-400 hover:text-gray-900">✕</button>
            </div>

            <form method="post" class="mt-4 space-y-3.5">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_product">
                <input type="hidden" id="edit_id" name="product_id" value="">

                <div>
                    <label for="edit_name" class="label">Product Name</label>
                    <input id="edit_name" name="name" type="text" required maxlength="200" class="field">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="edit_price" class="label">Price (₦)</label>
                        <input id="edit_price" name="price" type="text" inputmode="decimal" required class="field">
                    </div>
                    <div>
                        <label for="edit_stock" class="label">Stock Units</label>
                        <input id="edit_stock" name="stock" type="number" min="0" max="1000000" required class="field">
                    </div>
                </div>

                <div>
                    <label for="edit_category" class="label">Category</label>
                    <input id="edit_category" name="category" type="text" maxlength="80" class="field">
                </div>

                <div>
                    <label for="edit_image_url" class="label">Image URL</label>
                    <input id="edit_image_url" name="image_url" type="url" maxlength="600" class="field">
                </div>

                <div>
                    <label for="edit_description" class="label">Description</label>
                    <textarea id="edit_description" name="description" rows="3" maxlength="2000" class="field resize-none"></textarea>
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" id="edit_is_active" name="is_active" value="1" class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    <label for="edit_is_active" class="text-xs font-semibold text-gray-900">Product is active and visible in store &amp; WhatsApp AI</label>
                </div>

                <div class="mt-5 flex justify-end gap-2 border-t border-gray-100 pt-4">
                    <button type="button" onclick="closeEditModal()" class="btn-secondary !py-2 text-xs">Cancel</button>
                    <button type="submit" class="btn-primary !py-2 text-xs">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditModal(product) {
            document.getElementById('edit_id').value = product.id;
            document.getElementById('edit_name').value = product.name;
            document.getElementById('edit_price').value = product.price;
            document.getElementById('edit_stock').value = product.stock;
            document.getElementById('edit_category').value = product.category;
            document.getElementById('edit_image_url').value = product.image_url || '';
            document.getElementById('edit_description').value = product.description || '';
            document.getElementById('edit_is_active').checked = !!product.is_active;

            document.getElementById('edit-modal').classList.remove('hidden');
        }

        function closeEditModal() {
            document.getElementById('edit-modal').classList.add('hidden');
        }
    </script>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
