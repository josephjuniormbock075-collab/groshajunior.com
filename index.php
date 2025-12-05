<?php
// Démarrer la session
session_start();

// Inclure le fichier de configuration
require_once 'config.php';

// Vérifier si l'utilisateur est connecté
$is_logged_in = is_logged_in();
$user_type = isset($_SESSION['user_type']) ? $_SESSION['user_type'] : '';
$user_name = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : '';
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : '';

// Récupérer les paramètres du site
$settings = [];
$stmt = $pdo->query("SELECT * FROM parametres_site");
while ($row = $stmt->fetch()) {
    $settings[$row['cle']] = $row['valeur'];
}

// Récupérer les catégories depuis la base de données
$categories_stmt = $pdo->query("SELECT * FROM categories ORDER BY nom");
$categories = $categories_stmt->fetchAll();

// Récupérer les produits populaires (en vedette)
$products_stmt = $pdo->query("
    SELECT p.*, c.nom as categorie_nom 
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    WHERE p.est_actif = TRUE 
    ORDER BY p.est_en_vedette DESC, p.date_creation DESC 
    LIMIT 8
");
$products = $products_stmt->fetchAll();

// Compter les articles du panier
$cart_count = cart_count();

// Récupérer les produits favoris de l'utilisateur connecté
$favorites = [];
if ($is_logged_in) {
    $stmt = $pdo->prepare("
        SELECT produit_id 
        FROM favoris 
        WHERE utilisateur_id = ?
    ");
    $stmt->execute([$user_id]);
    $favorites = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Traitement de l'ajout au panier depuis la page d'accueil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $_SESSION['error'] = "Token de sécurité invalide.";
        header('Location: index.php');
        exit;
    }
    
    $product_id = intval($_POST['product_id']);
    $quantity = isset($_POST['quantity']) ? max(1, intval($_POST['quantity'])) : 1;
    
    // Vérifier si le produit existe
    $stmt = $pdo->prepare("SELECT * FROM produits WHERE id = ? AND est_actif = TRUE");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();
    
    if ($product) {
        if ($is_logged_in) {
            // Ajouter au panier dans la base de données pour les utilisateurs connectés
            $stmt = $pdo->prepare("
                INSERT INTO panier (utilisateur_id, produit_id, quantite, date_ajout)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE quantite = quantite + VALUES(quantite)
            ");
            $stmt->execute([$user_id, $product_id, $quantity]);
        } else {
            // Ajouter au panier en session pour les utilisateurs non connectés
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            if (isset($_SESSION['cart'][$product_id])) {
                $_SESSION['cart'][$product_id] += $quantity;
            } else {
                $_SESSION['cart'][$product_id] = $quantity;
            }
        }
        
        $_SESSION['success'] = "Produit ajouté au panier!";
    } else {
        $_SESSION['error'] = "Produit non trouvé.";
    }
    
    header('Location: ' . ($_POST['redirect'] ?? 'index.php'));
    exit;
}

// Récupérer les messages de session
$success_message = $_SESSION['success'] ?? null;
$error_message = $_SESSION['error'] ?? null;
$info_message = $_SESSION['info'] ?? null;

// Nettoyer les messages de session après les avoir récupérés
unset($_SESSION['success'], $_SESSION['error'], $_SESSION['info']);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?> - Votre marketplace camerounaise</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Open+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: <?php echo htmlspecialchars($settings['primary_color'] ?? '#FF6B00'); ?>;
            --primary-dark: <?php echo htmlspecialchars($settings['primary_dark'] ?? '#E05D00'); ?>;
            --black: <?php echo htmlspecialchars($settings['secondary_color'] ?? '#222222'); ?>;
            --white: #FFFFFF;
            --gray-light: #F5F5F5;
            --gray: #E0E0E0;
            --gray-dark: #888888;
            --success: <?php echo htmlspecialchars($settings['accent_color'] ?? '#28A745'); ?>;
            --warning: #FFC107;
            --danger: #DC3545;
            --shadow: 0 4px 12px rgba(0,0,0,0.1);
            --radius: 8px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Open Sans', sans-serif;
            color: var(--black);
            background-color: var(--white);
            line-height: 1.6;
        }
        
        h1, h2, h3, h4, h5, h6 {
            font-family: 'Inter', sans-serif;
            font-weight: 600;
        }
        
        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 15px;
        }
        
        /* Header */
        header {
            background-color: var(--white);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
        }
        
        .logo {
            display: flex;
            align-items: center;
        }
        
        .logo img {
            height: 40px;
        }
        
        .logo h1 {
            font-size: 24px;
            margin-left: 10px;
            color: var(--primary);
        }
        
        .search-bar {
            flex: 1;
            max-width: 500px;
            margin: 0 20px;
            position: relative;
        }
        
        .search-bar input {
            width: 100%;
            padding: 12px 45px 12px 15px;
            border: 1px solid var(--gray);
            border-radius: var(--radius);
            font-size: 16px;
        }
        
        .search-bar button {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--primary);
            font-size: 18px;
            cursor: pointer;
        }
        
        .header-actions {
            display: flex;
            align-items: center;
        }
        
        .action-btn {
            position: relative;
            margin-left: 20px;
            color: var(--black);
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            font-size: 14px;
        }
        
        .action-btn i {
            font-size: 20px;
            margin-bottom: 4px;
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background-color: var(--primary);
            color: var(--white);
            font-size: 12px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .nav-categories {
            background-color: var(--primary);
            padding: 12px 0;
        }
        
        .categories-list {
            display: flex;
            justify-content: space-between;
            list-style: none;
        }
        
        .categories-list a {
            color: var(--white);
            text-decoration: none;
            font-weight: 500;
            padding: 5px 10px;
            border-radius: var(--radius);
            transition: background-color 0.3s;
        }
        
        .categories-list a:hover {
            background-color: var(--primary-dark);
        }
        
        /* Hero Section */
        .hero {
            background: linear-gradient(rgba(0,0,0,0.4), rgba(0,0,0,0.4)), url('<?php echo htmlspecialchars($settings['hero_image'] ?? 'https://images.unsplash.com/photo-1591081658714-f576fb7ea3ed?ixlib=rb-4.0.3&auto=format&fit=crop&w=1500&q=80'); ?>');
            background-size: cover;
            background-position: center;
            color: var(--white);
            padding: 80px 0;
            text-align: center;
            margin-bottom: 40px;
        }
        
        .hero-content {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .hero h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
        }
        
        .hero p {
            font-size: 1.2rem;
            margin-bottom: 30px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background-color: var(--primary);
            color: var(--white);
            border: none;
            border-radius: var(--radius);
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.3s;
        }
        
        .btn:hover {
            background-color: var(--primary-dark);
        }
        
        .btn-outline {
            background-color: transparent;
            border: 2px solid var(--white);
            color: var(--white);
        }
        
        .btn-outline:hover {
            background-color: var(--white);
            color: var(--primary);
        }
        
        /* Featured Categories */
        .section-title {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
            padding-bottom: 15px;
        }
        
        .section-title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 3px;
            background-color: var(--primary);
        }
        
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .category-card {
            background-color: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: transform 0.3s;
            text-decoration: none;
            color: var(--black);
        }
        
        .category-card:hover {
            transform: translateY(-5px);
        }
        
        .category-img {
            height: 160px;
            background-color: var(--gray);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .category-img i {
            font-size: 64px;
            color: var(--primary);
        }
        
        .category-info {
            padding: 15px;
            text-align: center;
        }
        
        /* Featured Products */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .product-card {
            background-color: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: transform 0.3s;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
        }
        
        .product-img {
            height: 200px;
            background-color: var(--gray-light);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        
        .product-img img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        
        .product-img i {
            font-size: 64px;
            color: var(--gray-dark);
        }
        
        .product-badge {
            position: absolute;
            top: 10px;
            left: 10px;
            background-color: var(--primary);
            color: var(--white);
            padding: 5px 10px;
            border-radius: var(--radius);
            font-size: 12px;
            font-weight: 600;
        }
        
        .product-info {
            padding: 15px;
        }
        
        .product-title {
            font-size: 16px;
            margin-bottom: 8px;
            height: 40px;
            overflow: hidden;
        }
        
        .product-price {
            font-weight: 700;
            color: var(--primary);
            font-size: 18px;
            margin-bottom: 12px;
        }
        
        .old-price {
            text-decoration: line-through;
            color: var(--gray-dark);
            font-size: 14px;
            margin-right: 8px;
        }
        
        .product-actions {
            display: flex;
            justify-content: space-between;
        }
        
        .add-to-cart {
            flex: 1;
            background-color: var(--primary);
            color: var(--white);
            border: none;
            padding: 8px 12px;
            border-radius: var(--radius);
            cursor: pointer;
            font-weight: 600;
            transition: background-color 0.3s;
        }
        
        .add-to-cart:hover {
            background-color: var(--primary-dark);
        }
        
        .wishlist-btn {
            width: 40px;
            margin-left: 10px;
            background-color: var(--gray-light);
            border: none;
            border-radius: var(--radius);
            cursor: pointer;
            transition: background-color 0.3s;
        }
        
        .wishlist-btn:hover {
            background-color: var(--gray);
        }
        
        .wishlist-btn.active i {
            color: var(--danger);
        }
        
        /* Features Section */
        .features {
            background-color: var(--gray-light);
            padding: 60px 0;
            margin: 40px 0;
        }
        
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
        }
        
        .feature-card {
            text-align: center;
            padding: 20px;
        }
        
        .feature-icon {
            width: 70px;
            height: 70px;
            background-color: var(--primary);
            color: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 28px;
        }
        
        /* Mobile App Section */
        .mobile-app {
            display: flex;
            align-items: center;
            background-color: var(--primary);
            color: var(--white);
            border-radius: var(--radius);
            overflow: hidden;
            margin: 40px 0;
        }
        
        .app-content {
            flex: 1;
            padding: 40px;
        }
        
        .app-image {
            flex: 1;
            text-align: center;
            padding: 20px;
        }
        
        .app-image img {
            max-width: 300px;
        }
        
        .app-badges {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .app-badge {
            background-color: var(--black);
            padding: 10px 15px;
            border-radius: var(--radius);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Footer */
        footer {
            background-color: var(--black);
            color: var(--white);
            padding: 60px 0 20px;
        }
        
        .footer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }
        
        .footer-column h3 {
            margin-bottom: 20px;
            font-size: 18px;
        }
        
        .footer-links {
            list-style: none;
        }
        
        .footer-links li {
            margin-bottom: 10px;
        }
        
        .footer-links a {
            color: var(--gray);
            text-decoration: none;
            transition: color 0.3s;
        }
        
        .footer-links a:hover {
            color: var(--primary);
        }
        
        .social-links {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .social-links a {
            width: 40px;
            height: 40px;
            background-color: rgba(255,255,255,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            text-decoration: none;
            transition: background-color 0.3s;
        }
        
        .social-links a:hover {
            background-color: var(--primary);
        }
        
        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .header-top {
                flex-wrap: wrap;
            }
            
            .search-bar {
                order: 3;
                max-width: 100%;
                margin: 15px 0 0;
            }
            
            .categories-list {
                overflow-x: auto;
                padding-bottom: 10px;
            }
            
            .mobile-app {
                flex-direction: column;
            }
        }
        
        @media (max-width: 576px) {
            .hero h2 {
                font-size: 2rem;
            }
            
            .hero p {
                font-size: 1rem;
            }
            
            .categories-grid,
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .app-badges {
                flex-direction: column;
            }
        }
        
        /* Toast notifications */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            background-color: var(--success);
            color: white;
            padding: 15px 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 10px;
            transform: translateX(100%);
            transition: transform 0.3s ease;
        }
        
        .toast.show {
            transform: translateX(0);
        }
        
        .toast.error {
            background-color: var(--danger);
        }
        
        .toast i {
            font-size: 20px;
        }
        
        /* Messages */
        .alert {
            padding: 15px;
            border-radius: var(--radius);
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.2);
        }
        
        .alert-error {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.2);
        }
        
        .alert-info {
            background-color: rgba(23, 162, 184, 0.1);
            color: var(--info);
            border: 1px solid rgba(23, 162, 184, 0.2);
        }
        
    </style> 
</head>
<body>
    <!-- Toast notification container -->
    <div id="toast-container"></div>
   
    <!-- Header -->
    <header>
        <div class="container">
            <div class="header-top">
                <div class="logo">
                    <i class="fas fa-store" style="font-size: 32px; color: var(--primary);"></i>
                    <h1><?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?></h1>
                </div>
                
                <div class="search-bar">
                    <input type="text" placeholder="Rechercher un produit, une marque, une catégorie...">
                    <button><i class="fas fa-search"></i></button>
                </div>
                
                <div class="header-actions">
                    <?php if ($is_logged_in): ?>
                        <a href="#" class="action-btn" id="account-btn">
                            <i class="fas fa-user"></i>
                            <span><?php echo htmlspecialchars($user_name); ?></span>
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="action-btn">
                            <i class="fas fa-user"></i>
                            <span>Compte</span>
                        </a>
                    <?php endif; ?>
                    
                    <a href="wishlist.php" class="action-btn">
                        <i class="fas fa-heart"></i>
                        <span>Favoris</span>
                    </a>
                    <a href="cart.php" class="action-btn">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Panier</span>
                        <span class="cart-count"><?php echo $cart_count; ?></span>
                    </a>
                    
                    <?php if ($is_logged_in): ?>
                        <a href="logout.php" class="action-btn">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Déconnexion</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="nav-categories">
            <div class="container">
                <ul class="categories-list">
                    <?php foreach ($categories as $category): ?>
                        <li><a href="category.php?id=<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['nom']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </header>

    <!-- Messages d'alerte -->
    <?php if ($success_message): ?>
        <div class="container">
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="container">
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if ($info_message): ?>
        <div class="container">
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> <?php echo $info_message; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h2>Bienvenue sur <?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?></h2>
                <p>Découvrez les meilleurs produits camerounais et internationaux avec une livraison rapide et des paiements sécurisés.</p>
                <div class="hero-buttons">
                    <a href="#products" class="btn">Commencer mes achats</a>
                    <a href="register.php?type=vendeur" class="btn btn-outline">Devenir vendeur</a>
                </div>
            </div>
        </div>
    </section>

    <main class="container">
        <!-- Featured Categories -->
        <section>
            <h2 class="section-title">Catégories Populaires</h2>
            <div class="categories-grid">
                <?php foreach ($categories as $category): ?>
                    <a href="category.php?id=<?php echo $category['id']; ?>" class="category-card">
                        <div class="category-img">
                            <?php if (!empty($category['icone'])): ?>
                                <i class="<?php echo htmlspecialchars($category['icone']); ?>"></i>
                            <?php else: ?>
                                <i class="fas fa-tag"></i>
                            <?php endif; ?>
                        </div>
                        <div class="category-info">
                            <h3><?php echo htmlspecialchars($category['nom']); ?></h3>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Featured Products -->
        <section id="products">
            <h2 class="section-title">Produits Populaires</h2>
            <div class="products-grid">
                <?php foreach ($products as $product): ?>
                    <div class="product-card">
                        <div class="product-img">
                            <?php if (!empty($product['url_image'])): ?>
                                <img src="<?php echo htmlspecialchars($product['url_image']); ?>" alt="<?php echo htmlspecialchars($product['nom']); ?>">
                            <?php else: ?>
                                <i class="fas fa-image"></i>
                            <?php endif; ?>
                            
                            <?php if ($product['badge'] !== 'aucun'): ?>
                                <span class="product-badge">
                                    <?php 
                                    switch($product['badge']) {
                                        case 'nouveau': echo 'Nouveau'; break;
                                        case 'promo': echo 'Promo'; break;
                                        case 'solde': echo 'Solde'; break;
                                        default: echo '';
                                    }
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="product-info">
                            <h3 class="product-title"><?php echo htmlspecialchars($product['nom']); ?></h3>
                            <div class="product-price">
                                <?php if ($product['ancien_prix'] > 0): ?>
                                    <span class="old-price"><?php echo format_price($product['ancien_prix']); ?></span>
                                <?php endif; ?>
                                <?php echo format_price($product['prix']); ?>
                            </div>
                            <div class="product-actions">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                    <input type="hidden" name="add_to_cart" value="1">
                                    <input type="hidden" name="redirect" value="index.php">
                                    <button type="submit" class="add-to-cart">Ajouter</button>
                                </form>
                                <button class="wishlist-btn <?php echo in_array($product['id'], $favorites) ? 'active' : ''; ?>" data-product-id="<?php echo $product['id']; ?>">
                                    <i class="<?php echo in_array($product['id'], $favorites) ? 'fas' : 'far'; ?> fa-heart"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Features Section -->
        <section class="features">
            <div class="container">
                <h2 class="section-title">Pourquoi choisir <?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?>?</h2>
                <div class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-truck"></i>
                        </div>
                        <h3>Livraison Rapide</h3>
                        <p>Livraison dans tout le Cameroun en 24-72h</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <h3>Paiement Sécurisé</h3>
                        <p>Paiement par Mobile Money, carte bancaire ou à la livraison</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-undo"></i>
                        </div>
                        <h3>Retours Gratuits</h3>
                        <p>7 jours pour changer d'avis</p>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-headset"></i>
                        </div>
                        <h3>Support Client</h3>
                        <p>Assistance 7j/7 par téléphone, email et chat</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Mobile App Section -->
        <section class="mobile-app">
            <div class="app-content">
                <h2>Téléchargez notre application mobile</h2>
                <p>Commandez encore plus facilement et bénéficiez d'offres exclusives sur notre application mobile.</p>
                <div class="app-badges">
                    <div class="app-badge">
                        <i class="fab fa-google-play"></i>
                        <div>
                            <div>Disponible sur</div>
                            <div>Google Play</div>
                        </div>
                    </div>
                    <div class="app-badge">
                        <i class="fab fa-apple"></i>
                        <div>
                            <div>Télécharger sur</div>
                            <div>App Store</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="app-image">
                <i class="fas fa-mobile-alt" style="font-size: 200px;"></i>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                <div class="footer-column">
                    <h3><?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?></h3>
                    <p>Votre marketplace camerounaise préférée pour tous vos achats en ligne.</p>
                    <div class="social-links">
                        <?php if (!empty($settings['facebook_url'])): ?>
                            <a href="<?php echo htmlspecialchars($settings['facebook_url']); ?>"><i class="fab fa-facebook-f"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($settings['twitter_url'])): ?>
                            <a href="<?php echo htmlspecialchars($settings['twitter_url']); ?>"><i class="fab fa-twitter"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($settings['instagram_url'])): ?>
                            <a href="<?php echo htmlspecialchars($settings['instagram_url']); ?>"><i class="fab fa-instagram"></i></a>
                        <?php endif; ?>
                        <a href="#"><i class="fab fa-whatsapp"></i></a>
                    </div>
                </div>
                
                <div class="footer-column">
                    <h3>Informations</h3>
                    <ul class="footer-links">
                        <li><a href="#">À propos de nous</a></li>
                        <li><a href="#">Conditions d'utilisation</a></li>
                        <li><a href="#">Politique de confidentialité</a></li>
                        <li><a href="#">Politique de retour</a></li>
                        <li><a href="#">FAQ</a></li>
                    </ul>
                </div>
                
                <div class="footer-column">
                    <h3>Service Client</h3>
                    <ul class="footer-links">
                        <li><a href="#">Contactez-nous</a></li>
                        <li><a href="#">Suivi de commande</a></li>
                        <li><a href="#">Guide des tailles</a></li>
                        <li><a href="#">Livraison et paiement</a></li>
                        <li><a href="#">Retours et remboursements</a></li>
                    </ul>
                </div>
                
                <div class="footer-column">
                    <h3>Contact</h3>
                    <ul class="footer-links">
                        <?php if (!empty($settings['contact_address'])): ?>
                            <li><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($settings['contact_address']); ?></li>
                        <?php endif; ?>
                        <?php if (!empty($settings['contact_phone'])): ?>
                            <li><i class="fas fa-phone"></i> <?php echo htmlspecialchars($settings['contact_phone']); ?></li>
                        <?php endif; ?>
                        <?php if (!empty($settings['contact_email'])): ?>
                            <li><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($settings['contact_email']); ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; 2023 <?php echo htmlspecialchars($settings['site_name'] ?? 'Tendance Chic'); ?>. Tous droits réservés.</p>
            </div>
        </div>
    </footer>

    <script>
        // Fonction pour afficher les notifications toast
        function showToast(message, isError = false) {
            const toastContainer = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `toast ${isError ? 'error' : ''}`;
            toast.innerHTML = `
                <i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i>
                <span>${message}</span>
            `;
            
            toastContainer.appendChild(toast);
            
            // Afficher le toast
            setTimeout(() => toast.classList.add('show'), 100);
            
            // Cacher et supprimer le toast après 3 secondes
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Script pour le fonctionnement de la page d'accueil
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter au panier
            const addToCartButtons = document.querySelectorAll('.add-to-cart');
            addToCartButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const form = this.closest('form');
                    
                    // Soumettre le formulaire
                    fetch('index.php', {
                        method: 'POST',
                        body: new FormData(form)
                    })
                    .then(response => response.text())
                    .then(data => {
                        // Mettre à jour le compteur de panier
                        const cartCount = document.querySelector('.cart-count');
                        if (cartCount) {
                            cartCount.textContent = parseInt(cartCount.textContent) + 1;
                        }
                        
                        // Afficher un message de succès
                        showToast('Produit ajouté au panier!');
                    })
                    .catch(error => {
                        console.error('Erreur:', error);
                        showToast('Erreur lors de l\'ajout au panier', true);
                    });
                });
            });
            
            // Gestion des favoris
            const wishlistButtons = document.querySelectorAll('.wishlist-btn');
            wishlistButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const productId = this.dataset.productId;
                    const isActive = this.classList.contains('active');
                    const heartIcon = this.querySelector('i');
                    
                    // Changer l'apparence immédiatement
                    this.classList.toggle('active');
                    heartIcon.classList.toggle('far');
                    heartIcon.classList.toggle('fas');
                    
                    // Envoyer la requête AJAX
                    fetch('toggle_favorite.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `product_id=${productId}&action=${isActive ? 'remove' : 'add'}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (!data.success) {
                            // Annuler le changement si la requête a échoué
                            this.classList.toggle('active');
                            heartIcon.classList.toggle('far');
                            heartIcon.classList.toggle('fas');
                            showToast('Erreur lors de la mise à jour des favoris', true);
                        } else {
                            showToast(isActive ? 'Retiré des favoris' : 'Ajouté aux favoris');
                        }
                    })
                    .catch(error => {
                        console.error('Erreur:', error);
                        // Annuler le changement si la requête a échoué
                        this.classList.toggle('active');
                        heartIcon.classList.toggle('far');
                        heartIcon.classList.toggle('fas');
                        showToast('Erreur lors de la mise à jour des favoris', true);
                    });
                });
            });
            
            // Afficher les messages PHP sous forme de toasts
            <?php if ($success_message): ?>
                showToast('<?php echo addslashes($success_message); ?>');
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                showToast('<?php echo addslashes($error_message); ?>', true);
            <?php endif; ?>
        });
    </script>
</body>
</html>