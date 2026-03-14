<?php
// products.php
session_start();
require_once '../db_connect.php';

// Debug mode
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/product_debug.log');

// Admin authentication check
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../log_pages/login.php");
    exit;
}

// Helper function
function h($s){ return htmlspecialchars($s, ENT_QUOTES); }

// Initialize variables
$error = '';
$success = '';
$action = $_GET['action'] ?? 'list';

// Debug: Log all requests
// error_log("==========================================");
// error_log("Product Page Accessed - " . date('Y-m-d H:i:s'));
// error_log("Request Method: " . $_SERVER['REQUEST_METHOD']);
// error_log("GET Action: " . ($_GET['action'] ?? 'none'));
// error_log("POST Data: " . print_r($_POST, true));
// error_log("FILES Data: " . print_r($_FILES, true));

// ---------- Handle POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("=== POST REQUEST RECEIVED ===");
    
    // Add or edit product
    if (isset($_POST['save_product']) || isset($_POST['save_product_btn'])) {
        error_log("=== SAVE PRODUCT TRIGGERED ===");
        
        // Get form data
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $name = trim($_POST['name'] ?? '');
        $category_id = isset($_POST['category_id']) ? (int)$_POST['category_id'] : 0;
        $price = isset($_POST['price']) ? (float)$_POST['price'] : 0;
        $discount = isset($_POST['discount']) ? (float)$_POST['discount'] : 0;
        $stock = isset($_POST['stock']) ? (int)$_POST['stock'] : 0;
        $stock_status = $_POST['stock_status'] ?? 'in_stock';
        $description = trim($_POST['description'] ?? '');
        
        error_log("Product ID: $id");
        error_log("Product Name: $name");
        error_log("Price: $price");
        error_log("Discount: $discount");
        error_log("Stock: $stock");
        error_log("Category ID: $category_id");
        
        // Basic validation
        if (empty($name)) {
            $error = '❌ Product name is required.';
        } elseif ($price < 0) {
            $error = '❌ Price cannot be negative.';
        } elseif ($discount < 0) {
            $error = '❌ Discount cannot be negative.';
        } elseif ($discount > $price) {
            $error = '❌ Discount price cannot be higher than regular price.';
        } elseif ($stock < 0) {
            $error = '❌ Stock cannot be negative.';
        } else {
            try {
                // Check if we're updating or inserting
                if ($id > 0) {
                    // UPDATE existing product
                    error_log("=== UPDATING PRODUCT ID: $id ===");
                    
                    // First, verify the product exists
                    $checkStmt = $pdo->prepare("SELECT id FROM products WHERE id = ?");
                    $checkStmt->execute([$id]);
                    
                    if ($checkStmt->rowCount() === 0) {
                        $error = "❌ Product not found.";
                    } else {
                        // Update the product
                        $sql = "UPDATE products SET 
                                name = ?, 
                                category_id = ?, 
                                price = ?, 
                                discount_price = ?, 
                                stock = ?, 
                                stock_status = ?, 
                                description = ?, 
                                updated_at = NOW() 
                                WHERE id = ?";
                        
                        error_log("SQL Query: " . $sql);
                        error_log("Params: $name, $category_id, $price, $discount, $stock, $stock_status, $description, $id");
                        
                        $stmt = $pdo->prepare($sql);
                        $result = $stmt->execute([
                            $name, 
                            $category_id, 
                            $price, 
                            $discount, 
                            $stock, 
                            $stock_status, 
                            $description, 
                            $id
                        ]);
                        
                        if ($result) {
                            $rowsAffected = $stmt->rowCount();
                            error_log("UPDATE SUCCESS! Rows affected: $rowsAffected");
                            
                            // Verify the update
                            $verifyStmt = $pdo->prepare("SELECT name, price, discount_price, stock FROM products WHERE id = ?");
                            $verifyStmt->execute([$id]);
                            $updatedData = $verifyStmt->fetch();
                            error_log("Updated data: " . print_r($updatedData, true));
                            
                            // Handle file uploads if any
                            $uploaded_images = 0;
                            if (!empty($_FILES['images']['name'][0])) {
                                error_log("Processing image uploads...");
                                // Image upload code here (you can add your image upload logic)
                                $upload_dir = '../uploads/images/';
                                
                                foreach($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                                    if($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                                        $filename = time() . '_' . basename($_FILES['images']['name'][$key]);
                                        $target_file = $upload_dir . $filename;
                                        
                                        if(move_uploaded_file($tmp_name, $target_file)) {
                                            // Insert into database
                                            $is_main = ($uploaded_images === 0) ? 1 : 0;
                                            $imgStmt = $pdo->prepare("INSERT INTO product_images (product_id, filename, is_main) VALUES (?, ?, ?)");
                                            $imgStmt->execute([$id, $filename, $is_main]);
                                            $uploaded_images++;
                                        }
                                    }
                                }
                            }
                            
                            // Handle video upload
                            if (!empty($_FILES['video']['name'])) {
                                error_log("Processing video upload...");
                                $video_dir = '../uploads/videos/';
                                $video_name = time() . '_' . basename($_FILES['video']['name']);
                                $video_target = $video_dir . $video_name;
                                
                                if(move_uploaded_file($_FILES['video']['tmp_name'], $video_target)) {
                                    $vidStmt = $pdo->prepare("UPDATE products SET video = ? WHERE id = ?");
                                    $vidStmt->execute([$video_name, $id]);
                                }
                            }
                            
                            // Set success message
                            $_SESSION['success_message'] = '✅ Product updated successfully!';
                            if ($uploaded_images > 0) {
                                $_SESSION['success_message'] .= " 📸 $uploaded_images image(s) uploaded.";
                            }
                            
                            // Redirect back to edit page
                            header("Location: products.php?action=edit&id=" . $id);
                            exit();
                        } else {
                            $error = '❌ Failed to update product.';
                            $errorInfo = $stmt->errorInfo();
                            error_log("UPDATE FAILED: " . print_r($errorInfo, true));
                        }
                    }
                } else {
                    // INSERT new product
                    error_log("=== INSERTING NEW PRODUCT ===");
                    
                    $sql = "INSERT INTO products (name, category_id, price, discount_price, stock, stock_status, description, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                    
                    $stmt = $pdo->prepare($sql);
                    $result = $stmt->execute([
                        $name, 
                        $category_id, 
                        $price, 
                        $discount, 
                        $stock, 
                        $stock_status, 
                        $description
                    ]);
                    
                    if ($result) {
                        $product_id = $pdo->lastInsertId();
                        error_log("INSERT SUCCESS! New ID: $product_id");
                        
                        // Handle file uploads for new product
                        $uploaded_images = 0;
                        if (!empty($_FILES['images']['name'][0])) {
                            $upload_dir = '../uploads/images/';
                            
                            foreach($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                                if($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                                    $filename = time() . '_' . basename($_FILES['images']['name'][$key]);
                                    $target_file = $upload_dir . $filename;
                                    
                                    if(move_uploaded_file($tmp_name, $target_file)) {
                                        $is_main = ($uploaded_images === 0) ? 1 : 0;
                                        $imgStmt = $pdo->prepare("INSERT INTO product_images (product_id, filename, is_main) VALUES (?, ?, ?)");
                                        $imgStmt->execute([$product_id, $filename, $is_main]);
                                        $uploaded_images++;
                                    }
                                }
                            }
                        }
                        
                        $_SESSION['success_message'] = '✅ Product created successfully!';
                        if ($uploaded_images > 0) {
                            $_SESSION['success_message'] .= " 📸 $uploaded_images image(s) uploaded.";
                        }
                        
                        header("Location: products.php?action=edit&id=" . $product_id);
                        exit();
                    } else {
                        $error = '❌ Failed to create product.';
                        $errorInfo = $stmt->errorInfo();
                        error_log("INSERT FAILED: " . print_r($errorInfo, true));
                    }
                }
            } catch (PDOException $e) {
                $error = '❌ Database error: ' . $e->getMessage();
                error_log("PDO Exception: " . $e->getMessage());
                error_log("Error in file: " . $e->getFile() . " on line " . $e->getLine());
            }
        }
    }
    
    // Delete product
    if (isset($_POST['delete_product']) && !empty($_POST['product_id'])) {
        $pid = (int)$_POST['product_id'];
        try {
            // Delete images first
            $pdo->prepare("DELETE FROM product_images WHERE product_id=?")->execute([$pid]);
            // Delete product
            $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$pid]);
            $_SESSION['success_message'] = '✅ Product deleted successfully.';
            header("Location: products.php?action=list");
            exit();
        } catch (PDOException $e) {
            $error = '❌ Error deleting product: ' . $e->getMessage();
        }
    }
    
    // Delete image
    if (isset($_POST['delete_image']) && !empty($_POST['image_id'])) {
        $image_id = (int)$_POST['image_id'];
        $product_id = (int)$_POST['product_id'];
        
        try {
            $pdo->prepare("DELETE FROM product_images WHERE id=?")->execute([$image_id]);
            $_SESSION['success_message'] = '✅ Image deleted successfully.';
            header("Location: products.php?action=edit&id=" . $product_id);
            exit();
        } catch (PDOException $e) {
            $error = '❌ Error deleting image: ' . $e->getMessage();
        }
    }
    
    // Set main image
    if (isset($_POST['set_main_image']) && !empty($_POST['image_id'])) {
        $image_id = (int)$_POST['image_id'];
        $product_id = (int)$_POST['product_id'];
        
        try {
            $pdo->prepare("UPDATE product_images SET is_main=0 WHERE product_id=?")->execute([$product_id]);
            $pdo->prepare("UPDATE product_images SET is_main=1 WHERE id=?")->execute([$image_id]);
            $_SESSION['success_message'] = '✅ Main image updated successfully.';
            header("Location: products.php?action=edit&id=" . $product_id);
            exit();
        } catch (PDOException $e) {
            $error = '❌ Error setting main image: ' . $e->getMessage();
        }
    }
    
    // Delete video
    if (isset($_POST['delete_video']) && !empty($_POST['product_id'])) {
        $product_id = (int)$_POST['product_id'];
        
        try {
            $pdo->prepare("UPDATE products SET video=NULL WHERE id=?")->execute([$product_id]);
            $_SESSION['success_message'] = '✅ Video deleted successfully.';
            header("Location: products.php?action=edit&id=" . $product_id);
            exit();
        } catch (PDOException $e) {
            $error = '❌ Error deleting video: ' . $e->getMessage();
        }
    }
    
    // Add/edit category
    if (isset($_POST['save_category'])) {
        $cid = !empty($_POST['cid']) ? (int)$_POST['cid'] : null;
        $cname = trim($_POST['cname'] ?? '');
        
        if ($cname === '') {
            $error = '❌ Category name required.';
        } else {
            try {
                if ($cid) {
                    $pdo->prepare("UPDATE categories SET name=? WHERE id=?")->execute([$cname, $cid]);
                    $_SESSION['success_message'] = '✅ Category updated.';
                } else {
                    $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$cname]);
                    $_SESSION['success_message'] = '✅ Category added.';
                }
                header("Location: products.php?action=categories");
                exit();
            } catch (PDOException $e) {
                $error = '❌ Error saving category: ' . $e->getMessage();
            }
        }
    }
    
    // Delete category
    if (isset($_POST['delete_category'])) {
        $cid = (int)($_POST['cid'] ?? 0);
        
        try {
            // Check if category has products
            $checkStmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
            $checkStmt->execute([$cid]);
            $result = $checkStmt->fetch();
            
            if ($result['count'] > 0) {
                $error = '❌ Cannot delete category with existing products.';
            } else {
                $pdo->prepare("DELETE FROM categories WHERE id=?")->execute([$cid]);
                $_SESSION['success_message'] = '✅ Category deleted.';
                header("Location: products.php?action=categories");
                exit();
            }
        } catch (PDOException $e) {
            $error = '❌ Error deleting category: ' . $e->getMessage();
        }
    }
}

// Check for session success message
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Get statistics
try {
    $total_products = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
} catch (PDOException $e) {
    $total_products = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Products Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .card { margin-bottom: 1.5rem; }
        .btn-group-custom { gap: 8px; }
        .thumb { width: 120px; height: 90px; object-fit: cover; }
        .badge-in_stock { background-color: #28a745 !important; }
        .badge-out_of_stock { background-color: #dc3545 !important; }
        .badge-preorder { background-color: #ffc107 !important; color: #000; }
        .image-preview { width: 100px; height: 100px; object-fit: cover; }
        .debug-panel { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 5px; padding: 10px; margin-bottom: 15px; }
    </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1>📦 Products Management</h1>
        <div class="text-muted small">
            <i class="fas fa-database"></i> Total: <?php echo $total_products; ?> products
        </div>
    </div>

    <div class="mb-4">
        <div class="btn-group gap-2">
            <a href="?action=add" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add Product
            </a>
            <a href="?action=categories" class="btn btn-primary">
                <i class="fas fa-folder"></i> Categories
            </a>
            <a href="?action=list" class="btn btn-outline-secondary">
                <i class="fas fa-list"></i> View All
            </a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong><i class="fas fa-exclamation-circle"></i> Error:</strong> <?php echo h($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong><i class="fas fa-check-circle"></i> Success:</strong> <?php echo h($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

<?php if ($action === 'list'): ?>
    <?php
    try {
        $stmt = $pdo->query("
            SELECT p.*, c.name AS category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            ORDER BY p.id DESC
        ");
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        error_log("Products loaded: " . count($products));
    } catch (PDOException $e) {
        echo '<div class="alert alert-danger">❌ Error loading products: ' . h($e->getMessage()) . '</div>';
        $products = [];
    }
    ?>
    
    <?php if (empty($products)): ?>
        <div class="alert alert-info text-center py-5">
            <h5>No products found</h5>
            <a href="?action=add" class="btn btn-primary mt-3">
                <i class="fas fa-plus"></i> Add First Product
            </a>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach($products as $p): ?>
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex">
                                <?php
                                $main_img = null;
                                try {
                                    $imgStmt = $pdo->prepare("
                                        SELECT filename FROM product_images 
                                        WHERE product_id=? ORDER BY is_main DESC LIMIT 1
                                    ");
                                    $imgStmt->execute([$p['id']]);
                                    $main_img = $imgStmt->fetchColumn();
                                } catch (PDOException $e) {
                                    $main_img = null;
                                }
                                ?>
                                
                                <div class="flex-shrink-0">
                                    <img src="<?php echo !empty($main_img) ? '../uploads/images/' . h($main_img) : 'https://via.placeholder.com/120x90?text=No+Image'; ?>" 
                                         class="thumb rounded" alt="<?php echo h($p['name']); ?>"
                                         onerror="this.src='https://via.placeholder.com/120x90?text=Image+Error'">
                                </div>
                                
                                <div class="flex-grow-1 ms-3">
                                    <h6 class="card-title mb-1"><?php echo h($p['name']); ?></h6>
                                    <small class="text-muted">ID: <?php echo $p['id']; ?></small>
                                    
                                    <p class="small text-muted mb-1">
                                        <i class="fas fa-folder"></i> <?php echo h($p['category_name'] ?? 'Uncategorized'); ?>
                                    </p>
                                    
                                    <p class="mb-1">
                                        <strong>Price:</strong> 
                                        <?php if ($p['discount_price'] > 0): ?>
                                            <span class="text-danger"><del>$<?php echo number_format($p['price'], 2); ?></del></span>
                                            <span class="text-success fw-bold"> $<?php echo number_format($p['discount_price'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="fw-bold">$<?php echo number_format($p['price'], 2); ?></span>
                                        <?php endif; ?>
                                    </p>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-light text-dark">
                                            <i class="fas fa-cubes"></i> <?php echo (int)$p['stock']; ?> in stock
                                        </span>
                                        <span class="badge badge-<?php echo $p['stock_status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $p['stock_status'])); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="d-flex gap-2 mt-3">
                                        <a href="?action=edit&id=<?php echo $p['id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="product_id" value="<?php echo $p['id']; ?>">
                                            <button class="btn btn-danger btn-sm" name="delete_product"
                                                    onclick="return confirm('Delete this product?')">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($action === 'add' || $action === 'edit'): ?>
    <?php
    // Debug info
    error_log("=== DEBUG: In ADD/EDIT mode ===");
    error_log("Action: $action");
    
    $editing = ($action === 'edit');
    $product = [
        'id' => '', 
        'name' => '', 
        'category_id' => 0, 
        'price' => 0, 
        'discount_price' => 0, 
        'stock' => 0, 
        'stock_status' => 'in_stock', 
        'description' => '', 
        'video' => null
    ];
    
    // Fetch product data if editing
    if ($editing && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        error_log("=== DEBUG: Fetching product ID: $id ===");
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$id]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($prod) {
                $product = $prod;
                error_log("=== DEBUG: Product found ===");
                error_log("Product name: " . $product['name']);
                error_log("Product price: " . $product['price']);
            } else {
                echo '<div class="alert alert-danger">❌ Product not found.</div>';
                error_log("=== DEBUG: Product not found ===");
                exit;
            }
        } catch (PDOException $e) {
            echo '<div class="alert alert-danger">❌ Error loading product: ' . h($e->getMessage()) . '</div>';
            error_log("=== DEBUG: Error loading product: " . $e->getMessage());
            exit;
        }
    }
    
    // Fetch categories
    try {
        $cats = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        error_log("=== DEBUG: Categories count: " . count($cats));
    } catch (PDOException $e) {
        $cats = [];
        error_log("=== DEBUG: Error loading categories: " . $e->getMessage());
    }
    
    // Fetch images if editing
    $images = [];
    if ($editing && !empty($product['id'])) {
        try {
            $imgStmt = $pdo->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_main DESC, id ASC");
            $imgStmt->execute([$product['id']]);
            $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
            error_log("=== DEBUG: Images count: " . count($images));
        } catch (PDOException $e) {
            $images = [];
        }
    }
    ?>
    
    <?php if ($editing): ?>
    <!-- <div class="debug-panel small">
        <strong>Debug Info:</strong> 
        Editing Product ID: <?php echo $product['id']; ?> | 
        Name: "<?php echo h($product['name']); ?>" |
        Images: <?php echo count($images); ?>
    </div> -->
    <?php endif; ?>
    
    <form method="POST" enctype="multipart/form-data" id="productForm">
        <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
        <input type="hidden" name="save_product" value="1">
        
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">
                    <?php if ($editing): ?>
                        <i class="fas fa-edit"></i> Edit Product ID: <?php echo $product['id']; ?>
                    <?php else: ?>
                        <i class="fas fa-plus"></i> Add New Product
                    <?php endif; ?>
                </h5>
            </div>
            
            <div class="card-body">
                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Product Name *</label>
                            <input type="text" name="name" class="form-control" 
                                   value="<?php echo h($product['name']); ?>" required
                                   id="productName">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Category</label>
                            <select name="category_id" class="form-select" id="categoryId">
                                <option value="0">-- Select Category --</option>
                                <?php foreach($cats as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" 
                                        <?php echo ($c['id'] == $product['category_id']) ? 'selected' : ''; ?>>
                                        <?php echo h($c['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Price ($) *</label>
                                <input type="number" step="0.01" min="0" name="price" 
                                       class="form-control" 
                                       value="<?php echo number_format($product['price'], 2, '.', ''); ?>" 
                                       required id="productPrice">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Discount Price ($)</label>
                                <input type="number" step="0.01" min="0" name="discount" 
                                       class="form-control" 
                                       value="<?php echo number_format($product['discount_price'], 2, '.', ''); ?>"
                                       placeholder="0.00" id="productDiscount">
                                <small class="text-muted">Set to 0 for no discount</small>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Stock Quantity *</label>
                                <input type="number" min="0" name="stock" class="form-control" 
                                       value="<?php echo h($product['stock']); ?>" required id="productStock">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Stock Status</label>
                                <select name="stock_status" class="form-select" id="stockStatus">
                                    <option value="in_stock" <?php echo ($product['stock_status']=='in_stock') ? 'selected' : ''; ?>>✅ In stock</option>
                                    <option value="out_of_stock" <?php echo ($product['stock_status']=='out_of_stock') ? 'selected' : ''; ?>>❌ Out of stock</option>
                                    <option value="preorder" <?php echo ($product['stock_status']=='preorder') ? 'selected' : ''; ?>>📅 Pre-order</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Description</label>
                            <textarea name="description" class="form-control" rows="5" id="productDescription"><?php echo h($product['description']); ?></textarea>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0"><i class="fas fa-images"></i> Product Images</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Upload Images</label>
                                    <input type="file" name="images[]" multiple class="form-control" accept="image/*">
                                    <small class="text-muted">You can select multiple images</small>
                                </div>
                                
                                <?php if(!empty($images)): ?>
                                    <div class="mb-3">
                                        <h6 class="small fw-bold">Current Images:</h6>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php foreach($images as $im): ?>
                                                <div class="position-relative">
                                                    <img src="../uploads/images/<?php echo h($im['filename']); ?>" 
                                                         class="image-preview rounded"
                                                         onerror="this.src='https://via.placeholder.com/100x100?text=Error'">
                                                    <?php if($im['is_main']): ?>
                                                        <span class="badge bg-success position-absolute top-0 start-0 m-1">Main</span>
                                                    <?php endif; ?>
                                                    <div class="position-absolute top-0 end-0 m-1">
                                                        <?php if(!$im['is_main']): ?>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="image_id" value="<?php echo $im['id']; ?>">
                                                                <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                                <button type="submit" name="set_main_image" class="btn btn-sm btn-info" title="Set as main">
                                                                    <i class="fas fa-star"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="image_id" value="<?php echo $im['id']; ?>">
                                                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                            <button type="submit" name="delete_image" class="btn btn-sm btn-danger mt-1"
                                                                    onclick="return confirm('Delete this image?')" title="Delete image">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0"><i class="fas fa-video"></i> Product Video</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Upload Video</label>
                                    <input type="file" name="video" accept="video/*" class="form-control">
                                    <small class="text-muted">MP4 format recommended</small>
                                </div>
                                
                                <?php if(!empty($product['video'])): ?>
                                    <div class="mt-3">
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="badge bg-info me-2">Current Video</span>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                <button type="submit" name="delete_video" 
                                                        class="btn btn-danger btn-sm"
                                                        onclick="return confirm('Delete this video?')">
                                                    <i class="fas fa-trash"></i> Remove
                                                </button>
                                            </form>
                                        </div>
                                        <video width="100%" controls class="rounded">
                                            <source src="../uploads/videos/<?php echo h($product['video']); ?>" type="video/mp4">
                                            Your browser does not support the video tag.
                                        </video>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if ($editing): ?>
                        <div class="card">
                            <div class="card-header bg-light">
                                <h6 class="mb-0"><i class="fas fa-info-circle"></i> Product Info</h6>
                            </div>
                            <div class="card-body">
                                <p class="small mb-1">
                                    <strong>ID:</strong> <?php echo $product['id']; ?>
                                </p>
                                <p class="small mb-1">
                                    <strong>Created:</strong> 
                                    <?php echo !empty($product['created_at']) ? date('M d, Y H:i', strtotime($product['created_at'])) : 'N/A'; ?>
                                </p>
                                <p class="small mb-0">
                                    <strong>Updated:</strong> 
                                    <?php echo !empty($product['updated_at']) ? date('M d, Y H:i', strtotime($product['updated_at'])) : 'Never'; ?>
                                </p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary" name="save_product_btn" id="submitBtn">
                        <i class="fas fa-save"></i> 
                        <?php echo $editing ? 'Update Product' : 'Create Product'; ?>
                    </button>
                    
                    <?php if ($editing): ?>
                        <a href="?action=add" class="btn btn-success">
                            <i class="fas fa-plus"></i> Add New
                        </a>
                    <?php endif; ?>
                    
                    <a href="?action=list" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to List
                    </a>
                    
                    <?php if ($editing): ?>
                        <!-- <button type="button" class="btn btn-warning" onclick="testFormData()">
                            <i class="fas fa-bug"></i> Debug
                        </button> -->
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

<?php elseif ($action === 'categories'): ?>
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Add/Edit Category</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="categoryForm">
                        <input type="hidden" name="cid" id="categoryId" value="">
                        <div class="mb-3">
                            <label class="form-label">Category Name *</label>
                            <input type="text" name="cname" id="categoryName" class="form-control" required>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" name="save_category" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Category
                            </button>
                            <button type="button" onclick="clearCategoryForm()" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Existing Categories</h5>
                </div>
                <div class="card-body">
                    <?php
                    try {
                        $categories = $pdo->query("SELECT c.*, COUNT(p.id) as product_count FROM categories c LEFT JOIN products p ON c.id = p.category_id GROUP BY c.id ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
                        
                        if (empty($categories)): ?>
                            <div class="text-center py-4">
                                <p>No categories found</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group">
                                <?php foreach($categories as $cat): ?>
                                    <div class="list-group-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo h($cat['name']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo (int)$cat['product_count']; ?> product(s)
                                                </small>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <button onclick="editCategory(<?php echo $cat['id']; ?>, '<?php echo addslashes($cat['name']); ?>')" 
                                                        class="btn btn-sm btn-primary">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="cid" value="<?php echo $cat['id']; ?>">
                                                    <button type="submit" name="delete_category" class="btn btn-sm btn-danger" 
                                                            onclick="return confirm('Delete this category? <?php echo addslashes($cat['name']); ?>')"
                                                            <?php echo ($cat['product_count'] > 0) ? 'disabled title="Cannot delete category with products"' : ''; ?>>
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif;
                    } catch (PDOException $e) {
                        echo '<div class="alert alert-danger">Error loading categories: ' . h($e->getMessage()) . '</div>';
                    } ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Category management
function editCategory(id, name) {
    document.getElementById('categoryId').value = id;
    document.getElementById('categoryName').value = name;
    document.getElementById('categoryName').focus();
}

function clearCategoryForm() {
    document.getElementById('categoryId').value = '';
    document.getElementById('categoryName').value = '';
}

// Form validation
document.getElementById('productForm')?.addEventListener('submit', function(e) {
    const name = document.getElementById('productName')?.value.trim();
    const price = parseFloat(document.getElementById('productPrice')?.value);
    const discount = parseFloat(document.getElementById('productDiscount')?.value) || 0;
    const stock = parseInt(document.getElementById('productStock')?.value);
    
    console.log("Form validation triggered:");
    console.log("Name:", name);
    console.log("Price:", price);
    console.log("Discount:", discount);
    console.log("Stock:", stock);
    
    if (!name) {
        e.preventDefault();
        alert('❌ Product name is required.');
        return false;
    }
    
    if (isNaN(price) || price < 0) {
        e.preventDefault();
        alert('❌ Please enter a valid price (0 or higher).');
        return false;
    }
    
    if (discount < 0) {
        e.preventDefault();
        alert('❌ Discount cannot be negative.');
        return false;
    }
    
    if (discount > price) {
        e.preventDefault();
        alert('❌ Discount price cannot be higher than regular price.');
        return false;
    }
    
    if (isNaN(stock) || stock < 0) {
        e.preventDefault();
        alert('❌ Please enter a valid stock quantity (0 or higher).');
        return false;
    }
    
    // Show loading state
    const submitBtn = document.getElementById('submitBtn');
    if (submitBtn) {
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        submitBtn.disabled = true;
        
        // Allow form to submit
        return true;
    }
});

// Debug function to check form data
function testFormData() {
    const form = document.getElementById('productForm');
    const formData = new FormData(form);
    
    console.log("=== FORM DATA DEBUG ===");
    for (let [key, value] of formData.entries()) {
        console.log(key + ": " + value);
    }
    
    // Show in alert
    let alertText = "Form Data:\n";
    for (let [key, value] of formData.entries()) {
        alertText += key + ": " + value + "\n";
    }
    
    alert(alertText);
    
    // Send test request
    fetch('test_update.php?id=' + formData.get('id'), {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(data => {
        console.log("Test response:", data);
        alert("Test complete. Check console for details.");
    })
    .catch(error => {
        console.error("Test error:", error);
        alert("Test failed: " + error.message);
    });
}

// Auto-dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert').forEach(alert => {
        if (alert.classList.contains('show')) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }
    });
}, 5000);
</script>
</body>
</html>