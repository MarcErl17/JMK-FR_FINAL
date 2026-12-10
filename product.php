<?php require_once __DIR__ . "/includes/auth.php"; auth_boot(); require_once __DIR__ . "/includes/products.php"; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JMK FR FOODHOUSE | Products</title>
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ---------- Shared Design System ---------- */
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --primary: #982121;
            --surface: #6F1717;
            --dark: #3d0808;
            --accent: #ffd166;
            --accent-hover: #FF611D;
            --light: #fff5f5;
            --muted: #ffcccc;
            --border: #813531;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--primary);
            color: var(--light);
            line-height: 1.7;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a { color: inherit; text-decoration: none; }

        header {
            background: var(--dark);
            padding: 20px 8%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
            border-bottom: 2px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        header h1 {
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            letter-spacing: 1px;
            color: var(--accent);
        }

        nav {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        nav a {
            color: var(--light);
            font-size: 15px;
            font-weight: 500;
            padding: 8px 16px;
            border-radius: 25px;
            transition: all 0.3s ease;
        }

        nav a:hover,
        nav a.active {
            background: var(--accent);
            color: var(--primary);
            transform: translateY(-2px);
        }

        .page-title {
            font-family: 'Playfair Display', serif;
            font-size: 44px;
            color: var(--accent);
            text-align: center;
            padding-top: 50px;
        }

        .page-title::after {
            content: "";
            display: block;
            width: 70px;
            height: 4px;
            background: var(--accent);
            margin: 15px auto 0;
            border-radius: 5px;
        }

        .subtitle {
            text-align: center;
            color: var(--muted);
            font-style: italic;
            font-size: 17px;
            margin-top: 15px;
        }

        .btn {
            display: inline-block;
            background: var(--accent);
            color: var(--primary);
            border: none;
            padding: 12px 28px;
            border-radius: 30px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn:hover {
            background: var(--accent-hover);
            color: white;
            transform: translateY(-2px);
        }

        footer {
            background: var(--dark);
            border-top: 2px solid var(--accent);
            text-align: center;
            padding: 20px;
            margin-top: auto;
            font-size: 14px;
            color: var(--accent);
            letter-spacing: 1px;
        }

        /* ---------- Product Grid ---------- */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 30px;
            max-width: 1100px;
            width: 100%;
            margin: 50px auto;
            padding: 0 5%;
        }

        .product {
            background: white;
            color: #333;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .product:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.35);
        }

        .product img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 10px;
            border: 3px solid var(--border);
            margin-bottom: 16px;
            display: block;
        }

        .product h2 {
            font-family: 'Playfair Display', serif;
            font-size: 22px;
            color: var(--primary);
            margin-bottom: 6px;
        }

        .product .price {
            font-size: 20px;
            font-weight: 700;
            color: #E32929;
            margin-bottom: 16px;
        }

        .product .btn {
            width: 100%;
            background: var(--primary);
            color: white;
        }

        .product .btn:hover {
            background: var(--accent-hover);
        }

        /* ---------- Cart badge & toast ---------- */
        .cart-badge {
            display: none;
            background: var(--accent);
            color: var(--primary);
            font-size: 12px;
            font-weight: 700;
            min-width: 20px;
            height: 20px;
            line-height: 20px;
            text-align: center;
            border-radius: 10px;
            margin-left: 6px;
            padding: 0 6px;
        }

        nav a:hover .cart-badge,
        nav a.active .cart-badge {
            background: var(--primary);
            color: var(--accent);
        }

        .toast {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%) translateY(20px);
            background: var(--dark);
            color: var(--accent);
            border: 1px solid var(--accent);
            padding: 12px 24px;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 500;
            opacity: 0;
            pointer-events: none;
            transition: all 0.3s ease;
            z-index: 2000;
        }

        .toast.show {
            opacity: 1;
            transform: translateX(-50%) translateY(0);
        }

        /* ---------- Responsive ---------- */
        @media (max-width: 768px) {
            header {
                flex-direction: column;
                padding: 18px 5%;
            }

            header h1 {
                font-size: 24px;
            }

            nav a {
                font-size: 14px;
                padding: 6px 10px;
            }

            .page-title {
                font-size: 34px;
            }
        }
        .category-title { font-family: 'Playfair Display', serif; font-size: 32px; color: var(--accent); text-align: center; margin: 40px 0 4px; scroll-margin-top: 110px; }
        .category-sub { text-align: center; color: var(--muted); margin-bottom: 8px; }
    </style>
    <link rel="stylesheet" href="assets/css/nav-auth.css">
</head>
<body>
    <header>
        <h1>JMK FR FOODHOUSE</h1>
        <nav>
            <a href="index.php">Home</a>
            <a href="product.php" class="active">Product</a>
            <a href="cart.php">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="aboutus.php">About Us</a>
            <?php require __DIR__ . "/includes/nav_auth.php"; ?>
        </nav>
    </header>
    <?php require __DIR__ . "/includes/flash_banner.php"; ?>

    <h1 class="page-title">PRODUCTS</h1>
    <p class="subtitle">Everything you want is here!</p>

    <?php foreach (MENU_CATEGORIES as $key => [$title, $blurb]): ?>
    <h2 class="category-title" id="<?= $key ?>"><?= e($title) ?></h2>
    <?php if ($blurb): ?><p class="category-sub"><?= e($blurb) ?></p><?php endif; ?>
    <section class="product-grid">
        <?php foreach (PRODUCTS as $id => $p): if ($p['category'] !== $key) { continue; } ?>
        <article class="product" data-id="<?= e($id) ?>" data-name="<?= e($p['name']) ?>" data-price="<?= $p['price'] ?>" data-image="<?= e($p['image']) ?>">
            <img src="<?= e($p['image']) ?>" alt="<?= e($p['name']) ?>">
            <h2><?= e($p['name']) ?></h2>
            <p class="price">₱<?= number_format($p['price'], 2) ?></p>
            <button class="btn add-to-cart">Add to Cart</button>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endforeach; ?>

    <footer>
        <p>© 2026 JMK FR FOODHOUSE. All rights reserved.</p>
    </footer>
    <div class="toast" id="toast"></div>
    <script src="cart.js"></script>
    <script>
        var toast = document.getElementById('toast');
        var toastTimer;

        document.querySelectorAll('.add-to-cart').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var card = btn.closest('.product');
                Cart.add({
                    id: card.dataset.id,
                    name: card.dataset.name,
                    price: parseFloat(card.dataset.price),
                    image: card.dataset.image
                });
                toast.textContent = card.dataset.name + ' added to cart!';
                toast.classList.add('show');
                clearTimeout(toastTimer);
                toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 1800);
            });
        });
    </script>
</body>
</html>