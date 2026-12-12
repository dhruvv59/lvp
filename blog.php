<?php
@require_once __DIR__ . '/global-injector.php';
require_once 'admin/config.php';
if (!defined('NO_AUTO_TRACK')) {
    define('NO_AUTO_TRACK', true);
    require_once 'visitor-tracker.php';
}

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$page = max(1, $page);
$limit = 6;
$offset = ($page - 1) * $limit;

// Filters
$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$tag = isset($_GET['tag']) ? trim($_GET['tag']) : '';

// Fetch Posts
$posts = [];
$totalPosts = 0;
$totalPages = 0;
$outOfRangePage = false;
try {
    // Build Query Conditions
    $where = "WHERE p.status = 'Published'";
    $params = [];

    if (!empty($search)) {
        $where .= " AND (p.title LIKE :search OR p.content LIKE :search)";
        $params[':search'] = "%$search%";
    }

    if (!empty($category)) {
        $where .= " AND c.name = :category";
        $params[':category'] = $category;
    }

    if (!empty($tag)) {
        $where .= " AND p.tags LIKE :tag";
        $params[':tag'] = "%$tag%";
    }

    // 1. Get Total Count for Pagination
    $countSql = "SELECT COUNT(*) 
                 FROM blog_posts p 
                 LEFT JOIN blog_categories c ON p.category_id = c.id 
                 $where";
    $countStmt = $pdo->prepare($countSql);
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $totalPosts = (int) $countStmt->fetchColumn();
    $totalPages = (int) ceil($totalPosts / $limit);

    if ($totalPages > 0 && $page > $totalPages) {
        $outOfRangePage = true;
        http_response_code(404);
        $posts = [];
    }

    // 2. Get Posts
    if (!$outOfRangePage) {
        $sql = "SELECT p.*, c.name as category_name 
                FROM blog_posts p 
                LEFT JOIN blog_categories c ON p.category_id = c.id 
                $where 
                ORDER BY p.created_at DESC, p.id DESC 
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Fetch Categories with Count
    $catSql = "SELECT c.name, COUNT(p.id) as count 
               FROM blog_categories c 
               LEFT JOIN blog_posts p ON c.id = p.category_id AND p.status = 'Published'
               GROUP BY c.id HAVING count > 0";
    $categories = $pdo->query($catSql)->fetchAll(PDO::FETCH_ASSOC);

    // Fetch Recent Posts (Sidebar)
    $recentSql = "SELECT title, slug, created_at, featured_image, image_alt_text FROM blog_posts WHERE status='Published' ORDER BY created_at DESC, id DESC LIMIT 3";
    $recentPosts = $pdo->query($recentSql)->fetchAll(PDO::FETCH_ASSOC);

    // Fetch Popular Tags
    $tags = [];
    $tagStmt = $pdo->query("SELECT tags FROM blog_posts WHERE status='Published' AND tags IS NOT NULL");
    while ($row = $tagStmt->fetch(PDO::FETCH_ASSOC)) {
        if (!empty($row['tags'])) {
            $postTags = explode(',', $row['tags']);
            foreach ($postTags as $t) {
                $t = trim($t);
                if ($t)
                    $tags[$t] = ($tags[$t] ?? 0) + 1;
            }
        }
    }
    arsort($tags);
    $popularTags = array_slice(array_keys($tags), 0, 15);

} catch (PDOException $e) {
    // Handle error
    $posts = [];
    $totalPosts = 0;
    $totalPages = 0;
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'www.lvprenewables.ie';
$baseUrl = $protocol . '://' . $host;
$canonicalParams = [];
if (!empty($search)) {
    $canonicalParams['q'] = $search;
}
if (!empty($category)) {
    $canonicalParams['category'] = $category;
}
if (!empty($tag)) {
    $canonicalParams['tag'] = $tag;
}
if ($page > 1) {
    $canonicalParams['page'] = $page;
}
$canonicalUrl = $baseUrl . '/blog';
if (!empty($canonicalParams)) {
    $canonicalUrl .= '?' . http_build_query($canonicalParams);
}

$isPrimaryArchive = empty($search) && empty($category) && empty($tag) && $page === 1 && !$outOfRangePage;
$robotsMeta = $isPrimaryArchive ? 'index, follow' : 'noindex, follow';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog - LVP Renewables</title>
    <meta name="robots" content="<?= htmlspecialchars($robotsMeta) ?>" />
    <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl) ?>">

    <!-- Open Graph Tags -->
    <meta property="og:title" content="Blog - LVP Renewables">
    <meta property="og:description" content="LVP Renewables installs high-performance solar panels across Ireland.">
    <meta property="og:image"
        content="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg">
    <meta property="og:url" content="https://www.lvprenewables.ie/blog">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="LVP Renewables">

    <!-- Twitter Card Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Blog - LVP Renewables">
    <meta name="twitter:description" content="LVP Renewables installs high-performance solar panels across Ireland.">
    <meta name="twitter:image"
        content="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg">

    <!-- Local SEO Geo Tags -->
    <meta name="geo.region" content="IE-D" />
    <meta name="geo.placename" content="Finglas, Dublin 11" />
    <meta name="geo.position" content="53.4026;-6.3204" />
    <meta name="ICBM" content="53.4026, -6.3204" />

    <!-- Author Tag -->
    <meta name="author" content="LVP Renewables">
    <link rel="icon" type="image/x-icon" href="favicon.ico">
    <link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="favicon-48x48.png">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo filemtime('assets/css/styles.css'); ?>">
    <link rel="stylesheet" href="assets/css/responsive.css?v=<?php echo filemtime('assets/css/responsive.css'); ?>">

    <link rel="stylesheet" href="assets/css/blog.css?v=<?php echo filemtime('assets/css/blog.css'); ?>">
    <!-- Favicons -->
    <link rel="icon" type="image/x-icon" href="favicon.ico?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png?v=2">
    <link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png?v=2">
    <link rel="icon" type="image/png" sizes="48x48" href="favicon-48x48.png?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png?v=2">
</head>

<body>
    <!-- Premium Top Bar -->
    <div class="top-bar">
        <div class="top-bar-container">
            <!-- Left: Contact -->
            <div class="top-bar-left">
                <div class="contact-item">
                    <i class="fa-solid fa-phone"></i>
                    <span>Call Us: <strong>(01) 8643838</strong></span>
                </div>
            </div>

            <!-- Right: Actions -->
            <div class="top-bar-right">
                <!-- Socials -->
                <div class="social-icons-top">
                    <a href="https://www.facebook.com/LVPRenewables"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://www.linkedin.com/company/lvp-renewables-ltd/"><i
                            class="fa-brands fa-linkedin-in"></i></a>
                    <a href="https://www.instagram.com/lvp_renewables/"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://wa.me/353879631715"><i class="fa-brands fa-whatsapp"></i></a>
                </div>

                <div class="top-sep"></div>

                <!-- Buttons -->
                <div class="top-btn-group">
                    <a href="brochures" class="top-btn btn-glass-dl">
                        <i class="fa-solid fa-file-arrow-down"></i> Brochure
                    </a>
                    <a href="solar-panel-financing" class="top-btn btn-gradient-fin">
                        Apply Finance
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Navbar -->
    <nav class="navbar">
        <div class="logo">
            <a href="https://www.lvprenewables.ie">
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777448378/LVP/lvp_logo_tai2ku.png"
                    alt="LVP Renewables">
            </a>
        </div>
        <div class="hamburger">
            <span class="bar"></span>
            <span class="bar"></span>
            <span class="bar"></span>
        </div>
        <ul class="nav-links">
            <!-- Mobile Header inside Drawer -->
            <li class="mobile-only mobile-nav-header">
                <div class="header-content">
                    <a href="https://www.lvprenewables.ie">
                        <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777448378/LVP/lvp_logo_tai2ku.png"
                            alt="LVP Logo" class="mobile-drawer-logo">
                    </a>
                    <div class="close-menu-btn"><i class="fa-solid fa-xmark"></i></div>
                </div>
            </li>
            <li><a href="https://www.lvprenewables.ie" class="active">Home</a></li>
            <li class="dropdown">
                <a href="#">About Us <i class="fa-solid fa-chevron-down dropdown-icon"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="why-us">Why Us?</a></li>
                    <li><a href="our-company">Our Company</a></li>
                    <li><a href="how-we-work">How We Work</a></li>
                    <li><a href="gallery">Gallery</a></li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="our-products">Our Products <i class="fa-solid fa-chevron-down dropdown-icon"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="solar-hot-water-panels">Hot Water</a></li>

                    <li class="dropdown-sub">
                        <a href="thermodynamic-solar-panels" class="d-flex-between">
                            <span>Thermodynamic Solar Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="eco-solar-energy">Eco Unit</a></li>
                            <li><a href="solar-box-unit">Solar Box Unit</a></li>
                        </ul>
                    </li>
                    <li><a href="domestic-pv-solar-panels">Electricity Generation</a></li>
                    <li class="dropdown-sub">
                        <a href="photovoltaic-pv-panels" class="d-flex-between">
                            <span>Photovoltaic &ndash; PV Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="domestic-pv-solar-panels">Domestic PV</a></li>
                            <li><a href="commercial-solar-pv-panels">Commercial PV</a></li>
                        </ul>
                    </li>

                    <!-- <li><a href="thermodynamic-solar-block">Thermodynamic Solar Block</a></li> -->
                    <li><a href="battery-storage">Battery Storage</a></li>
                    <li><a href="car-charger">Zappi Car Charger</a></li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="#">Grants <i class="fa-solid fa-chevron-down dropdown-icon"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="residential-solar-pv-grant">Residential Solar PV Grant</a></li>
                    <li><a href="tams-3-grants">TAMS 3 Grants</a></li>
                    <li><a href="non-domestic-microgen-grant">Non- Domestic Microgen Grant</a></li>
                    <!--<li><a href="free-solar-panels-in-schools">Free Solar Panels in Schools</a></li>-->
                </ul>
            </li>


            <li class="dropdown">
                <a href="#">Residential<i class="fa-solid fa-chevron-down dropdown-icon"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="solar-hot-water-panels">Hot Water</a></li>

                    <li class="dropdown-sub">
                        <a href="thermodynamic-solar-panels" class="d-flex-between">
                            <span>Thermodynamic Solar Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="eco-solar-energy">Eco Unit</a></li>
                            <li><a href="solar-box-unit">Solar Box Unit</a></li>
                        </ul>
                    </li>
                    <li><a href="domestic-pv-solar-panels">Electricity Generation</a></li>
                    <li class="dropdown-sub">
                        <a href="photovoltaic-pv-panels" class="d-flex-between">
                            <span>Photovoltaic &ndash; PV Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="domestic-pv-solar-panels">Domestic PV</a></li>
                            <li><a href="commercial-solar-pv-panels">Commercial PV</a></li>
                        </ul>
                    </li>
                    <li><a href="residential-case-studies">Residential Case Studies</a></li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="#">Commercial <i class="fa-solid fa-chevron-down dropdown-icon"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="commercial-solar-pv-panels">Commercial PV</a></li>
                    <li><a href="generate-hot-water">Generate Hot Water</a></li>
                    <li><a href="commercial-case-studies">Commercial Case Studies</a></li>
                </ul>
            </li>
            <li><a href="blog">Blogs</a></li>
            <li><a href="contact">Contact Us</a></li>
            <!-- Mobile Extras -->
            <li class="mobile-only custom-mobile-item">
                <a href="tel:018643838" class="mobile-phone"><i class="fa-solid fa-phone"></i> (01) 8643838</a>
            </li>
            <li class="mobile-only custom-mobile-item">
                <div class="mobile-btn-group" style="flex-direction: column;">
                    <!-- Brochure -->
                    <a href="brochures" class="top-btn btn-glass-dl">
                        <i class="fa-solid fa-file-arrow-down"></i> Brochure
                    </a>
                    <!-- Get a Quote (High Priority) -->
                    <a href="get-quote" class="mobile-quote-btn pulse-animation" style="margin: 10px 0;">
                        <i class="fa-solid fa-file-invoice-dollar"></i> Get a Quote
                    </a>
                    <!-- Finance -->
                    <a href="solar-panel-financing" class="top-btn btn-gradient-fin">
                        Apply for finance
                    </a>
                </div>
            </li>
        </ul>
        <a href="get-quote" class="contact-btn">Get a Quote</i></a>
    </nav>

    <!-- Page Header -->
    <header class="page-header">
        <div class="header-content">
            <h1>News & Insights</h1>
            <p>From solar innovations to grant updates, stay informed with the latest from LVP Renewables.</p>

            <!-- Mobile Search Bar -->
            <div class="mobile-only" style="margin-top: 25px; width: 100%; padding: 0 20px;">
                <form class="search-form" action="blog" method="GET" style="max-width: 400px; margin: 0 auto;">
                    <input type="text" name="q" placeholder="Search blog..." class="search-input"
                        style="background: rgba(255,255,255,0.95); border: none; box-shadow: 0 5px 15px rgba(0,0,0,0.2);">
                    <button type="submit" class="search-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
            </div>
        </div>
    </header>

    <div class="blog-container">
        <!-- Main Content Area -->
        <main id="blog-posts-container">
            <?php if (count($posts) > 0): ?>
                <?php foreach ($posts as $post): ?>
                    <?php
                    $date = date('F j, Y', strtotime($post['created_at']));
                    $imageSrc = !empty($post['featured_image']) ? $post['featured_image'] : 'https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777529490/LVP/img-lvp_logo.png';
                    $link = $post['slug'];
                    ?>
                    <article class="blog-post-card">
                        <div class="post-image-wrapper">
                            <span class="post-category-tag">
                                <?= htmlspecialchars($post['category_name'] ?: 'General') ?>
                            </span>
                            <a href="<?= $link ?>"><img src="<?= $imageSrc ?>"
                                    alt="<?= htmlspecialchars(!empty($post['image_alt_text']) ? $post['image_alt_text'] : $post['title']) ?>"
                                    class="post-image"
                                    onerror="this.src='https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777448378/LVP/lvp_logo_tai2ku.png'"></a>
                        </div>
                        <div class="post-content">
                            <div class="post-meta">
                                <span><i class="fa-regular fa-calendar"></i>
                                    <?= $date ?>
                                </span>
                                <span><i class="fa-regular fa-user"></i>
                                    <?= htmlspecialchars($post['author'] ?: 'Admin') ?>
                                </span>
                            </div>
                            <h2 class="post-title"><a href="<?= $link ?>">
                                    <?= htmlspecialchars($post['title']) ?>
                                </a></h2>
                            <p class="post-excerpt">
                                <?= htmlspecialchars(substr($post['excerpt'], 0, 150)) . (strlen($post['excerpt']) > 150 ? '...' : '') ?>
                            </p>
                            <a href="<?= $link ?>" class="read-more">Read Full Article <i
                                    class="fa-solid fa-arrow-right"></i></a>
                        </div>
                    </article>
                <?php endforeach; ?>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <?php
                    $paginationUrl = function ($pageNum) use ($search, $category, $tag) {
                        $params = [];
                        if (!empty($search)) {
                            $params['q'] = $search;
                        }
                        if (!empty($category)) {
                            $params['category'] = $category;
                        }
                        if (!empty($tag)) {
                            $params['tag'] = $tag;
                        }
                        if ($pageNum > 1) {
                            $params['page'] = $pageNum;
                        }
                        return 'blog' . (!empty($params) ? '?' . http_build_query($params) : '');
                    };

                    $range = 2;
                    $start = max(1, $page - $range);
                    $end = min($totalPages, $page + $range);

                    if ($page <= $range + 1) {
                        $end = min($totalPages, 1 + ($range * 2));
                    }
                    if ($page >= $totalPages - $range) {
                        $start = max(1, $totalPages - ($range * 2));
                    }
                    ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?= htmlspecialchars($paginationUrl($page - 1)) ?>" class="page-link" aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></a>
                        <?php endif; ?>

                        <?php
                        if ($start > 1) {
                            echo '<a href="' . htmlspecialchars($paginationUrl(1)) . '" class="page-link">1</a>';
                            if ($start > 2) {
                                echo '<span class="page-dots">&hellip;</span>';
                            }
                        }

                        for ($i = $start; $i <= $end; $i++) {
                            $activeClass = ($i == $page) ? 'active' : '';
                            echo '<a href="' . htmlspecialchars($paginationUrl($i)) . '" class="page-link ' . $activeClass . '">' . $i . '</a>';
                        }

                        if ($end < $totalPages) {
                            if ($end < $totalPages - 1) {
                                echo '<span class="page-dots">&hellip;</span>';
                            }
                            echo '<a href="' . htmlspecialchars($paginationUrl($totalPages)) . '" class="page-link">' . $totalPages . '</a>';
                        }
                        ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= htmlspecialchars($paginationUrl($page + 1)) ?>" class="page-link" aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div
                    style="text-align: center; padding: 50px; background: white; border-radius: 12px; border: 1px solid #eee;">
                    <i class="fa-regular fa-folder-open" style="font-size: 3rem; color: #ccc; margin-bottom: 20px;"></i>
                    <h3>No Posts Found</h3>
                    <p style="color: #888;">We haven't published any articles yet. Check back soon!</p>
                </div>
            <?php endif; ?>
        </main>

        <!-- Sidebar -->
        <aside>
            <!-- Search Widget -->
            <div class="sidebar-widget">
                <h3 class="widget-title">Search</h3>
                <form class="search-form" action="blog" method="GET">
                    <input type="text" name="q" placeholder="Search articles..." class="search-input">
                    <button type="submit" class="search-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
            </div>

            <!-- Categories Widget -->
            <div class="sidebar-widget">
                <h3 class="widget-title">Categories</h3>
                <ul class="categories-list">
                    <?php foreach ($categories as $cat): ?>
                        <li><a href="blog?category=<?= urlencode($cat['name']) ?>">
                                <?= htmlspecialchars($cat['name']) ?> <span>(
                                    <?= $cat['count'] ?>)
                                </span>
                            </a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Recent Posts Widget -->
            <div class="sidebar-widget">
                <h3 class="widget-title">Recent Posts</h3>
                <?php foreach ($recentPosts as $rPost): ?>
                    <div class="recent-post-item">
                        <a href="<?= $rPost['slug'] ?>"><img
                                src="<?= $rPost['featured_image'] ?: 'https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777529490/LVP/img-lvp_logo.png' ?>"
                                alt="<?= htmlspecialchars(!empty($rPost['image_alt_text']) ? $rPost['image_alt_text'] : $rPost['title']) ?>"
                                class="recent-post-img"
                                onerror="this.src='https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777448378/LVP/lvp_logo_tai2ku.png'"></a>
                        <div class="recent-post-info">
                            <h4><a href="<?= $rPost['slug'] ?>">
                                    <?= htmlspecialchars($rPost['title']) ?>
                                </a></h4>
                            <span><i class="fa-regular fa-calendar"></i>
                                <?= date('M j, Y', strtotime($rPost['created_at'])) ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Tags Widget -->
            <?php if (!empty($popularTags)): ?>
                <div class="sidebar-widget tags-cloud">
                    <h3 class="widget-title">Popular Tags</h3>
                    <div>
                        <?php foreach ($popularTags as $tag): ?>
                            <a href="blog?tag=<?= urlencode($tag) ?>" class="tag-link">#
                                <?= htmlspecialchars($tag) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- CTA Widget -->
            <div class="sidebar-widget"
                style="background: linear-gradient(135deg, #ec5e2a, #d44d1e); color: white; text-align: center;">
                <h3 style="color: white; font-size: 1.5rem; margin-bottom: 15px;">Ready to Switch?</h3>
                <p style="margin-bottom: 25px; opacity: 0.9;">Get your free, no-obligation quote today and start saving.
                </p>
                <a href="get-quote" class="btn-primary"
                    style="width: 100%; justify-content: center; background: white; color: #ec5e2a;">Get A Quote</a>
            </div>

        </aside>
    </div>

    <!-- Footer -->
    <footer class="main-footer">
        <div class="footer-content">
            <!-- Col 1: Logo & About -->
            <div class="footer-col footer-logo-col">
                <a href="https://www.lvprenewables.ie">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448361/LVP/logo-2009_jmfebc.png"
                        alt="LVP Renewables" style="height: 80px;">
                </a>
                <p>Empowering Ireland with sustainable energy solutions since 1974. We specialize in cutting-edge solar
                    technologies, ensuring energy independence and a greener future for every home. Join the renewable
                    revolution today and experience the difference with our expert team.
                </p>
            </div>

            <!-- Col 2: Contact Info -->
            <div class="footer-col">
                <h4>Contact Us</h4>
                <ul class="contact-info-list">
                    <li>
                        <i class="fa-solid fa-location-dot"></i>
                        <span>LVP Renewables, Unit D2, North City Business Park, Finglas, Dublin 11. Eircode
                            D11X497</span>
                    </li>
                    <li>
                        <i class="fa-solid fa-phone"></i>
                        <span>+353 (0)1 8643838</span>
                    </li>
                    <li>
                        <i class="fa-solid fa-envelope"></i>
                        <span>info@lvprenewables.ie</span>
                    </li>
                </ul>
            </div>

            <!-- Col 3: Quick Links -->
            <div class="footer-col">
                <h4>Quick Links</h4>
                <ul class="footer-links-list">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="our-products">Our Products</a></li>
                    <li><a href="contact">Contact Us</a></li>
                    <li><a href="terms-and-conditions">Terms and Conditions</a></li>
                    <li><a href="privacy-policy">Privacy Policy</a></li>
                </ul>
            </div>

            <!-- Col 4: Our Solutions (Replaced Newsletter) -->
            <div class="footer-col">
                <h4>Our Solutions</h4>
                <ul class="footer-links-list">
                    <li><a href="residential-solar-pv-grant">Residential Solar</a></li>
                    <li><a href="commercial-solar-pv-panels">Commercial Solar</a></li>
                    <li><a href="solar-hot-water-panels">Thermodynamic Hot Water</a></li>
                    <li><a href="solar-panel-financing">Solar Financing</a></li>
                    <li><a href="solar-panels-for-home-cost-price-ireland">Solar Panel Prices</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>&copy; 2026 LVP Renewables Ltd. All Rights Reserved. | <a
                    href="https://www.linkedin.com/in/jaydipbhalani-jd-seo-infotech/" target="_blank"
                    rel="noopener noreferrer">Maintained by JD SEO Infotech</a></p>
            <div class="footer-socials">
                <a href="https://www.facebook.com/LVPRenewables" class="social-icon"><i
                        class="fa-brands fa-facebook-f"></i></a>
                <a href="https://www.linkedin.com/company/lvp-renewables-ltd/" class="social-icon"><i
                        class="fa-brands fa-linkedin-in"></i></a>
                <a href="https://www.instagram.com/lvp_renewables/" class="social-icon"><i
                        class="fa-brands fa-instagram"></i></a>
            </div>
        </div>
    </footer>

    <!-- WhatsApp Floating Button -->
    <a href="https://wa.me/353879631715" class="whatsapp-float" target="_blank" rel="noopener noreferrer">
        <i class="fa-brands fa-whatsapp"></i>
    </a>

    <script src="assets/js/script.js?v=<?php echo filemtime('assets/js/script.js'); ?>"></script>

</body>

</html>