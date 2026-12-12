<?php
@require_once __DIR__ . '/global-injector.php';
require_once 'admin/config.php';


function lvp_time_elapsed_string($datetime, $full = false)
{
    if (empty($datetime)) {
        return "Recently";
    }

    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return "Recently";
    }

    $seconds = time() - $timestamp;
    if ($seconds <= 0) {
        return 'just now';
    }

    $units = array(
        'year' => 31536000,
        'month' => 2592000,
        'week' => 604800,
        'day' => 86400,
        'hour' => 3600,
        'minute' => 60,
        'second' => 1,
    );

    $parts = array();
    foreach ($units as $label => $value) {
        if ($seconds >= $value) {
            $count = (int) floor($seconds / $value);
            $parts[] = $count . ' ' . $label . ($count > 1 ? 's' : '');
            $seconds -= $count * $value;

            if (!$full) {
                break;
            }
        }
    }

    return !empty($parts) ? implode(', ', $parts) . ' ago' : 'just now';
}

function lvp_normalize_avatar_color($avatarColor)
{
    $allowed = array(
        'bg-blue',
        'bg-red',
        'bg-green',
        'bg-purple',
        'bg-orange',
        'purple',
        'blue',
        'orange',
    );

    if (in_array($avatarColor, $allowed, true)) {
        return $avatarColor;
    }

    return 'bg-blue';
}

function lvp_get_homepage_reviews($pdo, $limit = 5)
{
    if (!isset($pdo)) {
        return array();
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT name, avatar_initial, avatar_color, avatar_image, review_text, stars, review_date, source
             FROM reviews
             WHERE status = 'Published'
             ORDER BY review_date DESC, id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', (int) $limit, PDO::PARAM_INT);
        $stmt->execute();
        $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reviews as &$review) {
            $review['stars'] = (int) $review['stars'];
            if ($review['stars'] < 1) {
                $review['stars'] = 1;
            } elseif ($review['stars'] > 5) {
                $review['stars'] = 5;
            }

            $review['avatar_color'] = lvp_normalize_avatar_color($review['avatar_color']);
            $review['time_ago'] = lvp_time_elapsed_string($review['review_date']);
        }
        unset($review);

        return $reviews;
    } catch (Exception $e) {
        return array();
    }
}

function lvp_get_static_homepage_reviews()
{
    return array(
        array(
            'name' => 'Michael D',
            'avatar_initial' => 'M',
            'avatar_color' => 'bg-blue',
            'avatar_image' => '',
            'review_text' => 'Very professional team from quote to installation. The system is working perfectly and communication was excellent throughout.',
            'stars' => 5,
            'review_date' => date('Y-m-d', strtotime('-10 days')),
            'time_ago' => '10 days ago',
            'source' => 'Google',
        ),
        array(
            'name' => 'Sarah K',
            'avatar_initial' => 'S',
            'avatar_color' => 'bg-green',
            'avatar_image' => '',
            'review_text' => 'Great experience with LVP Renewables. Clean installation, helpful advice, and noticeable savings on electricity bills.',
            'stars' => 5,
            'review_date' => date('Y-m-d', strtotime('-1 month')),
            'time_ago' => '1 month ago',
            'source' => 'Google',
        ),
        array(
            'name' => 'John P',
            'avatar_initial' => 'J',
            'avatar_color' => 'bg-orange',
            'avatar_image' => '',
            'review_text' => 'Reliable service and clear guidance on grants and paperwork. Highly recommended for anyone planning a solar upgrade.',
            'stars' => 5,
            'review_date' => date('Y-m-d', strtotime('-2 months')),
            'time_ago' => '2 months ago',
            'source' => 'Google',
        ),
    );
}

$homepageReviews = lvp_get_homepage_reviews($pdo, 5);
if (empty($homepageReviews)) {
    $homepageReviews = lvp_get_static_homepage_reviews();
}

$homepageReviewCount = count($homepageReviews);
$homepageReviewAverage = 0;
$homepageReviewSchemaItems = array();

if ($homepageReviewCount > 0) {
    $starTotal = 0;
    foreach ($homepageReviews as $review) {
        $starTotal += (int) $review['stars'];

        $reviewDate = '';
        if (!empty($review['review_date'])) {
            $timestamp = strtotime($review['review_date']);
            if ($timestamp !== false) {
                $reviewDate = date('Y-m-d', $timestamp);
            }
        }

        $item = array(
            '@type' => 'Review',
            'author' => array(
                '@type' => 'Person',
                'name' => $review['name'],
            ),
            'reviewBody' => $review['review_text'],
            'reviewRating' => array(
                '@type' => 'Rating',
                'ratingValue' => (int) $review['stars'],
                'bestRating' => 5,
                'worstRating' => 1,
            ),
        );

        if (!empty($reviewDate)) {
            $item['datePublished'] = $reviewDate;
        }

        $homepageReviewSchemaItems[] = $item;
    }

    $homepageReviewAverage = round($starTotal / $homepageReviewCount, 1);
}

$homepageReviewSchema = array();
if ($homepageReviewCount > 0) {
    $homepageReviewSchema = array(
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => 'LVP Renewables',
        'url' => 'https://www.lvprenewables.ie/',
        'aggregateRating' => array(
            '@type' => 'AggregateRating',
            'ratingValue' => $homepageReviewAverage,
            'reviewCount' => $homepageReviewCount,
            'bestRating' => 5,
            'worstRating' => 1,
        ),
        'review' => $homepageReviewSchemaItems,
    );
}


$homepageMarqueeReviews = $homepageReviewCount > 1 ? array_merge($homepageReviews, $homepageReviews) : $homepageReviews;


?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solar Panels Ireland | SEAI Approved Installer - LVP Renewables</title>
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://www.lvprenewables.ie/">
    <meta name="description"
        content="Get solar panels installed across Ireland by SEAI-registered experts. Claim up to €1,800 SEAI solar grant, plus €600 for a battery. Free solar quote.">

    <!-- Open Graph Tags -->
    <meta property="og:title" content="Solar Panels Ireland | SEAI Approved Installer - LVP Renewables">
    <meta property="og:description"
        content="Get solar panels installed across Ireland by SEAI-registered experts. Claim up to €1,800 SEAI solar grant, plus €600 for a battery. Free solar quote.">
    <meta property="og:image"
        content="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg">
    <meta property="og:url" content="https://www.lvprenewables.ie/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="LVP Renewables">

    <!-- Twitter Card Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Solar Panels Ireland | SEAI Approved Installer">
    <meta name="twitter:description"
        content="Claim up to €1,800 SEAI solar grant, plus €600 for a battery.">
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
    <!-- Preconnect & Preload for PageSpeed Optimization -->
    <link rel="preconnect" href="https://res.cloudinary.com">
    <link rel="preload" as="image"
        href="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo filemtime('assets/css/styles.css'); ?>">
    <link rel="stylesheet" href="assets/css/google-reviews.css">
    <link rel="stylesheet" href="assets/css/responsive.css?v=<?php echo filemtime('assets/css/responsive.css'); ?>">



    <script type="application/ld+json">
    <?php
    $localBusinessSchema = array(
        '@context' => 'https://schema.org',
        '@type' => 'LocalBusiness',
        'name' => 'LVP Renewables',
        'url' => 'https://www.lvprenewables.ie/',
        'logo' => 'https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448378/LVP/lvp_logo_tai2ku.png',
        'image' => 'https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg',
        'description' => 'LVP Renewables installs high-performance solar panels, thermodynamic solar hot water systems, and battery storage across Ireland. SEAI-approved installer.',
        'telephone' => '+35318643838',
        'address' => array(
            '@type' => 'PostalAddress',
            'streetAddress' => 'Unit D2, North City Business Park',
            'addressLocality' => 'Finglas, Dublin 11',
            'postalCode' => 'D11X497',
            'addressCountry' => 'IE'
        ),
        'geo' => array(
            '@type' => 'GeoCoordinates',
            'latitude' => 53.4026,
            'longitude' => -6.3204
        ),
        'openingHoursSpecification' => array(
            array(
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'opens' => '08:00',
                'closes' => '20:00'
            ),
            array(
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Saturday', 'Sunday'],
                'opens' => '09:00',
                'closes' => '17:00'
            )
        ),
        'areaServed' => 'Ireland',
        'priceRange' => '$$'
    );

    if ($homepageReviewCount > 0) {
        $localBusinessSchema['aggregateRating'] = array(
            '@type' => 'AggregateRating',
            'ratingValue' => $homepageReviewAverage,
            'reviewCount' => $homepageReviewCount,
            'bestRating' => 5,
            'worstRating' => 1,
        );
        $localBusinessSchema['review'] = $homepageReviewSchemaItems;
    }

    echo json_encode($localBusinessSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    ?>
    </script>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Start New FAQ Schema -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "FAQPage",
      "mainEntity": [{
        "@type": "Question",
        "name": "Are solar panels worth it in Ireland?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "Yes. With electricity prices continuing to rise, solar panels in Ireland typically pay for themselves within 6 to 10 years through reduced bills and income from exporting surplus electricity back to the grid. Combined with the SEAI grant and a 25-30 year panel lifespan, most households see strong long-term savings well beyond the payback period."
        }
      },
      {
        "@type": "Question",
        "name": "How long do solar panels last?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "Modern solar panels installed in Ireland are built to last 25 to 30 years, with most manufacturers offering performance warranties guaranteeing at least 80-85% efficiency after 25 years. Inverters generally need replacing once every 10 to 15 years, but the panels themselves require very little upkeep over their lifespan."
        }
      },
      {
        "@type": "Question",
        "name": "Can I sell back electricity generated by my solar panels?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "Yes. Under Ireland's Clean Export Guarantee (CEG) scheme, any surplus electricity your solar panels generate and don't use at home is automatically exported to the grid, and your energy supplier pays you for it. You'll need a smart meter to take advantage of this, which most homes in Ireland now have or can request from ESB Networks."
        }
      },
      {
        "@type": "Question",
        "name": "Do I need a battery with my solar panels?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "A battery isn't essential, but it lets you store unused daytime electricity for the evening or night rather than exporting it for a lower return. It's particularly worth considering if you're out of the house during daylight hours or want backup power. LVP Renewables can advise whether battery storage makes financial sense for your specific usage pattern."
        }
      },
      {
        "@type": "Question",
        "name": "How long does solar panel installation take?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "Most domestic solar panels installation in Ireland is completed within one to two days once your system has been designed and parts are on site. The full journey — from your initial survey and SEAI grant paperwork through to installation and switch-on — typically takes a few weeks, with LVP Renewables managing every stage so you don't have to chase permissions or paperwork yourself."
        }
      },
      {
        "@type": "Question",
        "name": "What does the solar panel installation process involve?",
        "acceptedAnswer": {
          "@type": "Answer",
          "text": "A professional solar panels installation in Ireland generally follows four steps: a home survey to assess your roof and energy needs, system design and a fixed quote, the SEAI grant application handled on your behalf, and finally the installation itself, carried out by a fully qualified and insured team. LVP Renewables oversees the entire process from first call to switch-on."
        }
      }]
    }
    </script>
    <!-- End New FAQ Schema -->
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
                        Apply for finance
                    </a>
                </div>
            </div>
        </div>
    </div>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="logo">
            <a href="https://www.lvprenewables.ie">
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448378/LVP/lvp_logo_tai2ku.png"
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
                        <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448378/LVP/lvp_logo_tai2ku.png"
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
                    <li><a href="hot-water">Hot Water</a></li>

                    <li class="dropdown-sub">
                        <a href="thermodynamic-solar-panels" class="d-flex-between">
                            <span>Thermodynamic Solar Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="eco-unit">Eco Unit</a></li>
                            <li><a href="solar-box-unit">Solar Box Unit</a></li>
                        </ul>
                    </li>
                    <li><a href="domestic-pv">Electricity Generation</a></li>
                    <li class="dropdown-sub">
                        <a href="photovoltaic-pv-panels" class="d-flex-between">
                            <span>Photovoltaic &ndash; PV Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="domestic-pv">Domestic PV</a></li>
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
                    <li><a href="hot-water">Hot Water</a></li>

                    <li class="dropdown-sub">
                        <a href="thermodynamic-solar-panels" class="d-flex-between">
                            <span>Thermodynamic Solar Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="eco-unit">Eco Unit</a></li>
                            <li><a href="solar-box-unit">Solar Box Unit</a></li>
                        </ul>
                    </li>
                    <li><a href="domestic-pv">Electricity Generation</a></li>
                    <li class="dropdown-sub">
                        <a href="photovoltaic-pv-panels" class="d-flex-between">
                            <span>Photovoltaic &ndash; PV Panels</span>
                            <i class="fa-solid fa-chevron-right dropdown-sub-icon"></i>
                        </a>
                        <ul class="dropdown-sub-menu">
                            <li><a href="domestic-pv">Domestic PV</a></li>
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

    <!-- Hero Section -->
    <header class="hero">
        <!-- Background Image Container -->
        <div class="hero-bg-slider">
            <div class="hero-bg active"
                style="background-image: url('https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529413/LVP/img-irish_solar_home_real.jpg');">
            </div>
            <div class="hero-bg"
                style="background-image: url('https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529386/LVP/img-hero_new.jpg');">
            </div>
            <div class="hero-bg"
                style="background-image: url('https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529418/LVP/img-hero_family.jpg');">
            </div>
        </div>

        <div class="hero-overlay"></div>
        <div class="hero-content">

            <div class="text-slider">
                <!-- Slide 1 -->
                <div class="text-slide active">
                    <h1 class="hero-title">Ireland's Trusted<br>Solar Panels Installer</h1>
                    <p class="hero-subtitle">LVP Renewables installs high-performance solar panels across Ireland,
                        helping homeowners cut electricity bills by up to 70%. SEAI-approved and grant-ready — we handle
                        everything from survey to switch-on.</p>
                </div>
                <!-- Slide 2 -->
                <div class="text-slide">
                    <h2 class="hero-title">Sustainable Energy<br>For Your Future</h2>
                    <p class="hero-subtitle">With over 5,000 solar panel installations completed across Ireland and 40+
                        years of renewable energy expertise, LVP Renewables is one of Ireland's most experienced solar
                        installers. Reduce your energy bills, earn from excess generation, and future-proof your home.
                    </p>
                </div>
                <!-- Slide 3 -->
                <div class="text-slide">
                    <h2 class="hero-title">SEAI Registered<br>Company</h2>
                    <p class="hero-subtitle">Ireland's SEAI solar panel grant gives homeowners up to €1,800 off the cost
                        of solar PV installation. As a registered SEAI contractor, LVP Renewables processes your grant
                        application for you — at no extra charge.</p>
                </div>
            </div>

            <div class="hero-actions">
                <div class="stat-badge left">
                    <div class="icon-circle"><i class="fa-solid fa-water"></i>
                    </div>
                    <div class="text">
                        <span>Generate 100%</span>
                        <strong>Hot Water</strong>
                    </div>
                </div>

                <a href="get-price" class="btn-hero-cta">Get a Quick Price</a>

                <div class="stat-badge right">
                    <div class="icon-circle"><i class="fa-solid fa-bolt"></i>
                    </div>
                    <div class="text">
                        <span>Generate Free</span>
                        <strong>Electricity</strong>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Trusted Services Banner -->
    <div class="features-banner-wrapper">
        <div class="features-banner">
            <!-- Item 1 -->
            <div class="feature-item">
                <div class="f-icon"><i class="fa-solid fa-hand-holding-heart"></i></div>
                <div class="f-text">
                    <h3>Trusted Services</h3>
                    <p>We are trusted by our clients.</p>
                </div>
            </div>
            <!-- Item 2 -->
            <div class="feature-item">
                <div class="f-icon"><i class="fa-solid fa-headset"></i></div>
                <div class="f-text">
                    <h3>Customer Support</h3>
                    <p>Mon-Fri 8-8, Sat-Sun 9-5</p>
                </div>
            </div>
            <!-- Item 3 -->
            <div class="feature-item">
                <div class="f-icon"><i class="fa-solid fa-user-group"></i></div>
                <div class="f-text">
                    <h3>Well Experienced</h3>
                    <p>40+ years of experience</p>
                </div>
            </div>
        </div>
    </div>


    <!-- Smart Power Solutions (Interactive Section) -->
    <section class="smart-solutions-section">
        <div class="solutions-container">
            <!-- Col 1: Title & Button -->
            <div class="sol-info-col">
                <div class="sol-subtitle">Cleaner Future</div>
                <h2>Smart Power Solutions</h2>
                <a href="our-products" class="btn-all-services">
                    All Services <i class="fa-solid fa-arrow-right"></i>
                </a>
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448488/LVP/smart_power_solutions_ghpjmq.jpg"
                    alt="Smart Power Solutions" class="sol-deco-img">
            </div>

            <!-- Col 2: Interactive List -->
            <div class="sol-list-col">
                <!-- Item 1 (Active) -->
                <div class="sol-item active"
                    data-image="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448549/LVP/thermo_home_vdpgm4.jpg">
                    <div class="sol-item-content">
                        <i class="fa-solid fa-temperature-high"></i>
                        <span>Thermodynamic Solar Panels</span>
                    </div>
                    <a href="thermodynamic-solar-panels" class="sol-arrow"><i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <!-- Item 2 -->
                <div class="sol-item"
                    data-image="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447848/LVP/Domestic_PV_bbw0b2.png">
                    <div class="sol-item-content">
                        <i class="fa-solid fa-house-chimney"></i>
                        <span>Domestic PV</span>
                    </div>
                    <a href="domestic-pv" class="sol-arrow"><i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <!-- Item 3 -->
                <div class="sol-item"
                    data-image="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448435/LVP/photovoltaic_zl1fbw.jpg">
                    <div class="sol-item-content">
                        <i class="fa-solid fa-solar-panel"></i>
                        <span>Photovoltaic &ndash; PV Panels</span>
                    </div>
                    <a href="photovoltaic-pv-panels" class="sol-arrow"><i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <!-- Item 4 -->
                <div class="sol-item"
                    data-image="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447865/LVP/Dyness-box_ufqp93.png">
                    <div class="sol-item-content">
                        <i class="fa-solid fa-battery-full"></i>
                        <span>Battery Storage</span>
                    </div>
                    <a href="battery-storage" class="sol-arrow"><i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <!-- Item 5 -->
                <div class="sol-item"
                    data-image="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448110/LVP/Zappi_Smart_EV_Charger_xbilho.png">
                    <div class="sol-item-content">
                        <i class="fa-solid fa-charging-station"></i>
                        <span>Car Chargers</span>
                    </div>
                    <a href="car-charger" class="sol-arrow"><i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </div>

            <!-- Col 3: Image Preview -->
            <div class="sol-preview-col">
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448549/LVP/thermo_home_vdpgm4.jpg"
                    alt="Thermodynamic Solar Panels" class="sol-main-img">

                <!-- Floating Card -->
                <!-- <div class="intro-card">
                    <div class="play-icon"><i class="fa-solid fa-play"></i></div>
                    <div class="intro-text">
                        <h3>Watch Our Intro!</h3>
                        <p>Hendrerit natoque senectus metus volutpat maecenas.</p>
                    </div>
                </div> -->
            </div>
        </div>
    </section>


    <!-- Why Choose LVP Solar Panels - Redesigned -->
    <section class="why-us-split-section">
        <div class="why-us-split-container">
            <div class="why-us-full-header">
                <div class="why-us-header-flex">
                    <p class="why-us-intro why-us-intro-left-lock">
                        Looking for the best <strong><a href="solar-panels-ireland"
                                style="color:inherit; text-decoration:underline;">solar panels in Ireland</a></strong>?
                        All our systems are built for
                        long-term savings and reliable output in Irish weather. As specialists in <strong><a
                                href="https://www.lvprenewables.ie/lvp-renewables-a-step-by-step-guide-to-solar-panel-installation"
                                style="color:inherit; text-decoration:underline;">solar panels
                                installation in Ireland</a></strong>, we make the move to clean energy simple from start
                        to
                        finish.
                    </p>
                    <h2>Why Choose LVP Solar Panels Ireland?</h2>

                </div>
            </div>

            <!-- Left: visual -->
            <div class="why-us-visual-col">
                <div class="dashboard-wrapper">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448618/LVP/why_choose_us_gym2ow.jpg"
                        alt="Energy Overview Dashboard for Solar Panels Ireland" class="dashboard-img">
                </div>
            </div>

            <!-- Right: Benefits cards -->
            <div class="why-us-content-col">
                <div class="why-us-list">
                    <article class="why-us-list-item">
                        <div class="why-us-item-icon"><i class="fa-solid fa-euro-sign"></i></div>
                        <div class="why-us-item-text">
                            <h3>Lower Your Solar Panels Cost Ireland</h3>
                            <p>Our high-efficiency systems help you cut annual <a
                                    href="solar-panels-for-home-cost-price-ireland"
                                    style="color:inherit; text-decoration:underline; font-weight:600;">electricity bills
                                    by up to 70%</a> with
                                live performance tracking.</p>
                        </div>
                    </article>

                    <article class="why-us-list-item">
                        <div class="why-us-item-icon"><i class="fa-solid fa-leaf"></i></div>
                        <div class="why-us-item-text">
                            <h3>Premium PV Solar Panels Ireland</h3>
                            <p>We install premium <strong><a href="photovoltaic-pv-panels"
                                        style="color:inherit; text-decoration:underline;">pv solar panels in
                                        Ireland</a></strong> that perform efficiently
                                through cloudy and low-light conditions.</p>
                        </div>
                    </article>

                    <article class="why-us-list-item">
                        <div class="why-us-item-icon"><i class="fa-solid fa-circle-question"></i></div>
                        <div class="why-us-item-text">
                            <h3>Are Solar Panels Worth It Ireland?</h3>
                            <p>With rising energy prices, solar and battery storage deliver stronger savings, price
                                protection, and greater independence.</p>
                        </div>
                    </article>

                    <article class="why-us-list-item">
                        <div class="why-us-item-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                        <div class="why-us-item-text">
                            <h3>Grants for Solar Panels Ireland</h3>
                            <p>Get expert guidance on current <strong><a href="residential-solar-pv-grant"
                                        style="color:inherit; text-decoration:underline;">grants for solar panels in
                                        Ireland</a></strong> and
                                unlock up to <a href="residential-solar-pv-grant"
                                    style="color:inherit; text-decoration:underline; font-weight:600;">€2,400 in SEAI
                                    support</a>: up to €1,800 for solar PV plus €600 for a battery of 5kWh or larger.</p>
                        </div>
                    </article>
                </div>

                <div class="why-us-cta-strip">
                    <p>Need a quick estimate for your home?</p>
                    <a href="get-quote">Get Free Solar Quote <i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </section>

    <!-- Features & Testimonial Split Section -->
    <section class="features-split-section">
        <div class="features-split-container">
            <!-- Left: Testimonial Image Card -->
            <div class="feat-image-col">
                <div class="testimonial-image-card">
                    <!-- Ideally use a relevant image, here re-using hero_installation or similar high quality one -->
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448387/LVP/lvp_services_iiff0j.jpg"
                        alt="Solar Installation">
                    <!-- <div class="testi-overlay">
                        <i class="fa-solid fa-quote-left quote-icon"></i>
                        <p>We are delighted with our new solar panels. The team was professional, efficient, and the
                            system is working perfectly. Highly recommended for any Irish homeowner.</p>
                        <div class="author">
                            <strong>John Murphy</strong>
                            <span>Dublin</span>
                        </div>
                    </div> -->
                </div>
                <div class="feat-slider-dots">
                    <span class="f-dot"></span>
                    <span class="f-dot active"></span>
                    <span class="f-dot"></span>
                </div>
            </div>

            <!-- Right: Content -->
            <div class="feat-content-col">
                <div class="feat-label">
                    <span class="deco-line"></span> Check Out Our <span class="deco-line"></span>
                </div>
                <h2>Solar Panels, Inverters, And Storage Solutions</h2>

                <div class="feat-grid">
                    <!-- Item 1 -->
                    <div class="feat-item">
                        <div class="feat-icon-check"><i class="fa-solid fa-check"></i></div>
                        <div class="feat-text">
                            <h3>Tailored Solutions</h3>
                            <p>Custom solar panel systems in Ireland designed to match your specific energy needs and
                                roof structure.</p>
                        </div>
                    </div>
                    <!-- Item 2 -->
                    <div class="feat-item">
                        <div class="feat-icon-check"><i class="fa-solid fa-check"></i></div>
                        <div class="feat-text">
                            <h3>Expert Installation</h3>
                            <p>Our fully qualified and insured team delivers safe, efficient solar panel installation in
                                Ireland with a tidy finish.</p>
                        </div>
                    </div>
                    <!-- Item 3 -->
                    <div class="feat-item">
                        <div class="feat-icon-check"><i class="fa-solid fa-check"></i></div>
                        <div class="feat-text">
                            <h3>Premium Panels</h3>
                            <p>We use top-tier, high-efficiency solar panels in Ireland to ensure maximum energy
                                generation and performance.</p>
                        </div>
                    </div>
                    <!-- Item 4 -->
                    <div class="feat-item">
                        <div class="feat-icon-check"><i class="fa-solid fa-check"></i></div>
                        <div class="feat-text">
                            <h3>7 Days Support</h3>
                            <p>Our solar energy team in Ireland is available 8am–8pm Mon–Fri and 9am–5pm Sat–Sun to
                                support you.</p>
                        </div>
                    </div>
                </div>

                <a href="get-quote" class="btn-know-more">
                    Know More
                    <div class="btn-icon"><i class="fa-solid fa-arrow-right"></i></div>
                </a>
            </div>
        </div>
    </section>




    <!-- Stats & Visuals Section -->
    <!-- Professional Grid Section (Stats, Products, Commitment) -->
    <section class="professional-grid" id="products">

        <!-- Column 1: Stats & Why Choose -->
        <div class="grid-col stats-col">
            <div class="stat-block">
                <h3>40+</h3>
                <p>Years Experience</p>
            </div>
            <div class="stat-block">
                <h3>5000+</h3>
                <p>Installations</p>
            </div>
            <div class="why-choose-box">
                <p class="small-label" style="margin-bottom: 20px;">Why Choose LVP Renewables?</p>
                <p>We prioritize quality and customer satisfaction above all else. We work closely with our clients to
                    understand their specific needs and design custom solar panel solutions.</p>
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448463/LVP/roofer_installing_panels_cs76f4.jpg"
                    style="border-radius: 20px; height: 180px; object-fit: cover; width: 100%; margin-top: 20px;"
                    alt="LVP Renewables expert roofer installing solar panels in Ireland">
            </div>
        </div>

        <!-- Column 2: Our Products -->
        <div class="grid-col products-col">
            <div class="products-header-group">
                <h2>Renewable Energy<br>Solutions<br>For Every<br>Need</h2>
                <a href="get-quote" class="circle-btn-lime">
                    Get a<br>Quote <i class="fa-solid fa-arrow-right" style="margin-top: 5px;"></i>
                </a>
            </div>

            <div class="product-list">
                <!-- Item 1 -->
                <div class="prod-item active">
                    <div class="prod-header">
                        <span class="num">1</span>
                        <h3>Thermodynamic Solar Panels</h3>
                        <div class="icon"><i class="fa-solid fa-arrow-right"></i></div>
                    </div>
                    <div class="prod-body">
                        <p>Thermodynamic Solar Panels are perfect for Ireland for one simple reason. A single
                            thermodynamic solar panel application can offer a family of 6 people 100% of their required
                            hot water every single day of the year.</p>
                    </div>
                </div>
                <!-- Item 2 -->
                <div class="prod-item">
                    <div class="prod-header">
                        <span class="num">2</span>
                        <h3>Photovoltaic Solar Panels (PV)</h3>
                        <div class="icon"><i class="fa-solid fa-arrow-right"></i></div>
                    </div>
                    <div class="prod-body">
                        <p>PV Solar Panels are becoming ever more commonplace in the Irish marketplace. These panels
                            generate electricity free of cost from renewable solar energy.</p>
                    </div>
                </div>
                <!-- Item 3 -->
                <div class="prod-item">
                    <div class="prod-header">
                        <span class="num">3</span>
                        <h3>Solar Panel Grants (SEAI)</h3>
                        <div class="icon"><i class="fa-solid fa-arrow-right"></i></div>
                    </div>
                    <div class="prod-body">
                        <p>We guide you through the SEAI grant process to help reduce the cost of your installation.
                            Grants available for homeowners and businesses.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Column 3: Commitment/Benefits -->
        <div class="grid-col commitment-col">
            <p class="small-label">Conservation</p>
            <h2>Eco-Friendly Solar Panels Ireland Solutions</h2>

            <div class="commitment-img-card">
                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448599/LVP/tree_planting_ep2wm9.jpg"
                    alt="LVP Renewables tree planting conservation initiative in Ireland">
            </div>

            <p class="desc" style="margin-top: 30px;">As part of LVP Renewables’ conservation plan, we plant a tree for
                every solar panel system we install in Ireland. This helps offset the carbon footprint generated by our
                team during home surveys and solar panel installations across Ireland</p>
        </div>

    </section>

    <!-- Products We Offer Section -->
    <section class="products-offer-section">
        <div class="header-center">
            <p class="small-label">Our Examples</p>
            <h2>Solar Panel System Packages for Irish Homes</h2>
            <p class="sub-desc">Choose the perfect solar energy package for your home or business.</p>
        </div>

        <div class="offer-grid">
            <!-- Card 1: 6.6kW -->
            <div class="offer-card">
                <div class="offer-header">
                    <h3>4.6KW Solar System</h3>
                    <div class="type">Residential Standard</div>
                </div>
                <div class="offer-body">
                    <ul class="offer-features">
                        <li><i class="fa-solid fa-solar-panel"></i> 10 × 460W Panels</li>
                        <li><i class="fa-solid fa-microchip"></i> 5 KW Inverter</li>
                        <li><i class="fa-solid fa-house-chimney"></i> 20 m² Roof Area</li>
                        <li><i class="fa-solid fa-mobile-screen"></i>Smart Monitoring</li>
                    </ul>
                    <a href="get-quote" class="offer-btn">Get A Quote</a>
                </div>
            </div>

            <!-- Card 2: 10kW -->
            <div class="offer-card popular">
                <div class="tag">Most Popular</div>
                <div class="offer-header">
                    <h3>5.52KW Solar System</h3>
                    <div class="type">Residential Premium</div>
                </div>
                <div class="offer-body">
                    <ul class="offer-features">
                        <li><i class="fa-solid fa-solar-panel"></i> 12 × 460W Panels</li>
                        <li><i class="fa-solid fa-microchip"></i> 5 KW Inverter</li>
                        <li><i class="fa-solid fa-house-chimney"></i> 24 m² Roof Area</li>
                        <li><i class="fa-solid fa-battery-full"></i>Battery Storage</li>
                        <li><i class="fa-solid fa-mobile-screen"></i> Smart Monitoring</li>
                    </ul>
                    <a href="get-quote" class="offer-btn">Get A Quote</a>
                </div>
            </div>

            <!-- Card 3: 12kW -->
            <div class="offer-card">
                <div class="offer-header">
                    <h3>9.2KW Solar System</h3>
                    <div class="type">Large Residential</div>
                </div>
                <div class="offer-body">
                    <ul class="offer-features">
                        <li><i class="fa-solid fa-solar-panel"></i> 20 x 460W Panels</li>
                        <li><i class="fa-solid fa-microchip"></i> 5 KW Inverter</li>
                        <li><i class="fa-solid fa-house-chimney"></i> 40 m² Roof Area</li>
                        <li><i class="fa-solid fa-battery-full"></i>Battery Storage</li>
                        <li><i class="fa-solid fa-mobile-screen"></i> Smart Monitoring</li>
                    </ul>
                    <a href="get-quote" class="offer-btn">Get A Quote</a>
                </div>
            </div>
        </div>
    </section>

    <!-- NEW "Products We Offer" Section (Components) -->
    <section class="components-section">
        <div class="header-center">
            <p class="small-label">Top Components</p>
            <h2>Products We Offer</h2>
            <p class="sub-desc">There are some important things to think about before you choose components for your
                solar power systems. Here are our top 10 solar products</p>
        </div>

        <div class="components-container">
            <!-- Left: Brand Logos Grid -->
            <div class="brands-grid">
                <div class="brand-item active"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447897/LVP/Jinko_all_black_vbvooe.jpg">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448358/LVP/jinko-logo_qcm6tj.png"
                        alt="Jinko Solar Panels Supplier Ireland">
                </div>
                <!-- <div class="brand-item" data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447800/LVP/Astronergy_cosxbh.png"><img
                        src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447871/LVP/Energie_e81ckw.jpg" alt="Energie"></div> -->
                <!-- <div class="brand-item" data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447973/LVP/Seraphim_rup6h8.png"><img
                        src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448475/LVP/serapim_bvouy3.png" alt="Seraphim"></div> -->
                <!-- seraphim spelling as per file -->
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448525/LVP/solis-box_glxbg1.webp">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448537/LVP/solis-logo_alibaa.webp"
                        alt="Solis Solar Inverters Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447865/LVP/Dyness-box_ufqp93.png">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777528828/LVP/Dyness-logo.svg"
                        alt="Dyness Solar Battery Storage Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448610/LVP/weco-battery_f1hvcx.jpg">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448612/LVP/weco-logo_xakyqc.png"
                        alt="Weco Solar Battery Storage Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448402/LVP/myenergi-eddi-solar_d62js6.webp">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447913/LVP/Myenergy-logo_k9dqzm.png"
                        alt="Myenergi Eddi Solar Power Diverter Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447977/LVP/Sigenergy-battery_ulqxve.jpg">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777528852/LVP/sigenergy-logo.svg"
                        alt="Sigenergy Solar Battery Storage Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448648/LVP/zappi_bfiq0x.jpg">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448651/LVP/zappilogo_dapbyo.png"
                        alt="Zappi Smart EV Charger Installer Ireland">
                </div>
                <div class="brand-item"
                    data-highlight-src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448016/LVP/Solarbox_1_sx4ak0.jpg">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777528858/LVP/logo_energie.svg"
                        alt="Energie Thermodynamic Solar Panels Ireland">
                </div>
            </div>

            <!-- Right: Product Slider Highlight -->
            <div class="product-highlight-slider">
                <div class="highlight-shape-bg"></div>
                <div class="highlight-content">
                    <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777447897/LVP/Jinko_all_black_vbvooe.jpg"
                        alt="High efficiency solar panel installation in Ireland" class="product-img">
                    <div class="slider-controls">
                        <button class="s-btn prev"><i class="fa-solid fa-angle-left"></i></button>
                        <button class="s-btn next"><i class="fa-solid fa-angle-right"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </section>



    <!-- Energy Saving Tips Section -->
    <section class="energy-tips-section">
        <div class="header-center">
            <p class="small-label">Eco-Friendly Advice</p>
            <h2>Energy Saving Tips</h2>
            <p class="sub-desc">Simple changes and upgrades to make your home more efficient and sustainable.</p>
        </div>

        <div class="tips-container">
            <!-- Col 1: Renewable Resources -->
            <div class="tips-column">
                <div class="tips-col-header">
                    <div class="icon-box"><i class="fa-solid fa-sun secondary-icon"></i></div>
                    <h3>Renewable Resources</h3>
                </div>
                <div class="tips-list">
                    <!-- Item 1 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-solar-panel"></i></div>
                        <p><strong>Thermodynamic Solar Panels</strong> provide an ideal year-round hot water solution,
                            covering up to 100% of annual hot water needs.</p>
                    </div>
                    <!-- Item 2 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-compass"></i></div>
                        <p><strong>Passive Solar Design:</strong> Facing a house south to capture maximum daylight can
                            reduce overall energy bills by up to 30%.</p>
                    </div>
                    <!-- Item 3 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-house"></i></div>
                        <p>Adding a <strong>south-facing conservatory</strong> increases passive solar gains and
                            provides an insulating effect.</p>
                    </div>
                    <!-- Item 4 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-chart-pie"></i></div>
                        <p>Space and water heating account for over <strong>70% of home energy usage</strong>. Switching
                            to renewables slashes these costs.</p>
                    </div>
                    <!-- Item 5 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-tree"></i></div>
                        <p><strong>Wood is a carbon-neutral</strong> indigenous resource to Ireland, replacing imported
                            fossil fuels like oil and coal.</p>
                    </div>
                </div>
            </div>

            <!-- Col 2: Alternative Heating Systems -->
            <div class="tips-column">
                <div class="tips-col-header">
                    <div class="icon-box"><i class="fa-solid fa-fire-burner secondary-icon"></i></div>
                    <h3>Alternative Heating</h3>
                </div>
                <div class="tips-list">
                    <!-- Item 1 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-wind"></i></div>
                        <p><strong>Heat Pump Systems</strong> (ground, air, or water) combined with underfloor heating
                            are ideally suited to the Irish climate.</p>
                    </div>
                    <!-- Item 2 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-fire"></i></div>
                        <p>Modern <strong>wood burning stoves</strong> achieve up to 80% efficiency, compared to just
                            20-30% for traditional open fires.</p>
                    </div>
                    <!-- Item 3 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-leaf"></i></div>
                        <p><strong>Wood pellet/chip boilers</strong> offer a convenient alternative to gas or oil and
                            integrate easily into existing systems.</p>
                    </div>
                    <!-- Item 4 -->
                    <div class="tip-item">
                        <div class="tip-icon"><i class="fa-solid fa-fire-flame-simple"></i></div>
                        <p><strong>Wood log gasification boilers</strong> are highly efficient and suitable for homes
                            with access to forestry or agricultural wood sources.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="testimonials-section google-reviews-section">
        <div class="google-header text-center">
            <div class="google-logo-text">
                <span class="g-blue">G</span><span class="g-red">o</span><span class="g-yellow">o</span><span
                    class="g-blue">g</span><span class="g-green">l</span><span class="g-red">e</span> <span
                    class="g-dark">Reviews</span>
            </div>
            <h2>Take a look at our latest reviews.</h2>
            <p class="sub-desc" style="max-width: 600px; margin: 0 auto 40px;">See what our customers have to say about
                their experience with LVP Renewables.</p>
        </div>

        <div class="reviews-marquee">
            <div class="marquee-track" id="reviews-track">
                <?php foreach ($homepageMarqueeReviews as $review): ?>
                    <div class="review-card">
                        <div class="review-header">
                            <?php if (!empty($review['avatar_image'])): ?>
                                <img src="<?php echo htmlspecialchars($review['avatar_image'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($review['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover;">
                            <?php else: ?>
                                <div
                                    class="r-avatar <?php echo htmlspecialchars($review['avatar_color'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($review['avatar_initial'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            <?php endif; ?>

                            <div class="r-info">
                                <strong><?php echo htmlspecialchars($review['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span><?php echo htmlspecialchars($review['time_ago'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="r-google-icon">
                                <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448284/LVP/favicon_hjjvax.png"
                                    alt="Google review source">
                            </div>
                        </div>
                        <div class="r-stars" aria-label="<?php echo (int) $review['stars']; ?> out of 5 stars">
                            <?php for ($i = 1; $i <= (int) $review['stars']; $i++): ?>
                                <i class="fa-solid fa-star"></i>
                            <?php endfor; ?>
                        </div>
                        <p class="r-text"><?php echo htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="expert-cta-section">
        <div class="expert-cta-bg-wrapper">
            <div class="expert-cta-content-inner">
                <h2>Talk To Our Experts Now</h2>
                <p>Get the best advice and suitable solutions for your solar panels needs and the solar installation
                    process.
                    Speak with our LVP Renewables Experts NOW to get a customised quote on solar panels installation.
                </p>

                <!-- Redoing the box content strictly with structure -->
                <div class="expert-cta-box">
                    <div class="cta-phone-group">
                        <div class="cta-phone-icon-circle">
                            <!-- Using a simple icon, image was 24/7 service -->
                            <i class="fa-solid fa-phone-volume" style="font-size: 32px;"></i>
                        </div>
                        <div class="cta-phone-text">
                            <span class="cta-label">Why Wait? Dial Now!</span>
                            <a href="tel:018643838" class="cta-number">(01) 8643838</a>
                        </div>
                    </div>

                    <div class="cta-divider">OR</div>

                    <div class="cta-button-group">
                        <a href="get-quote" class="cta-request-btn">
                            Request A Free Quote <i class="fa-solid fa-angles-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section class="section-padding bg-light" style="background-color: #f8f9fa;">
        <div class="container">
            <div class="section-title text-center">
                <span class="sub-title"
                    style="color: #ec5e2a; font-weight: 600; text-transform: uppercase; font-size: 0.9rem;">Got
                    Questions?</span>
                <h2 style="font-size: 2.5rem; font-weight: 700; color: #333; margin-bottom: 10px;">Frequently Asked
                    Questions</h2>
                <div class="line mx-auto"
                    style="width: 50px; height: 3px; background-color: #ec5e2a; margin: 0 auto 20px auto;"></div>
                <p class="sub-desc"
                    style="max-width: 800px; margin: 0 auto 30px auto; color: #666; text-align: center;">Discover
                    everything you need to know about transitioning to renewable energy and maximizing your solar
                    investments in Ireland.</p>
            </div>

            <div class="faq-grid" style="max-width: 800px; margin: 0 auto; display: grid; gap: 20px;">
                <!-- FAQ Item 1 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        Are solar panels worth it in Ireland?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        Yes. With electricity prices continuing to rise, solar panels in Ireland typically pay for
                        themselves within 6 to 10 years through reduced bills and income from exporting surplus
                        electricity back to the grid. Combined with the SEAI grant and a 25-30 year panel lifespan, most
                        households see strong long-term savings well beyond the payback period.
                    </p>
                </div>
                <!-- FAQ Item 2 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        How long do solar panels last?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        Modern solar panels installed in Ireland are built to last 25 to 30 years, with most
                        manufacturers offering performance warranties guaranteeing at least 80-85% efficiency after 25
                        years. Inverters generally need replacing once every 10 to 15 years, but the panels themselves
                        require very little upkeep over their lifespan.
                    </p>
                </div>
                <!-- FAQ Item 3 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        Can I sell back electricity generated by my solar panels?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        Yes. Under Ireland's Clean Export Guarantee (CEG) scheme, any surplus electricity your solar
                        panels generate and don't use at home is automatically exported to the grid, and your energy
                        supplier pays you for it. You'll need a smart meter to take advantage of this, which most homes
                        in Ireland now have or can request from ESB Networks.
                    </p>
                </div>
                <!-- FAQ Item 4 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        Do I need a battery with my solar panels?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        A battery isn't essential, but it lets you store unused daytime electricity for the evening or
                        night rather than exporting it for a lower return. It's particularly worth considering if you're
                        out of the house during daylight hours or want backup power. LVP Renewables can advise whether
                        battery storage makes financial sense for your specific usage pattern.
                    </p>
                </div>
                <!-- FAQ Item 5 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        How long does solar panel installation take?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        Most domestic solar panels installation in Ireland is completed within one to two days once your
                        system has been designed and parts are on site. The full journey — from your initial survey and
                        SEAI grant paperwork through to installation and switch-on — typically takes a few weeks, with
                        LVP Renewables managing every stage so you don't have to chase permissions or paperwork
                        yourself.
                    </p>
                </div>
                <!-- FAQ Item 6 -->
                <div class="faq-item card-white"
                    style="padding: 25px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.05); background: #ffffff;">
                    <h4
                        style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem; color: #333; font-weight: 600;">
                        What does the solar panel installation process involve?
                        <i class="fa-solid fa-chevron-down"
                            style="font-size: 0.8em; color: #ec5e2a; transition: transform 0.3s ease;"></i>
                    </h4>
                    <p style="color: #666; margin-bottom: 0; line-height: 1.6;">
                        A professional solar panels installation in Ireland generally follows four steps: a home survey
                        to assess your roof and energy needs, system design and a fixed quote, the SEAI grant
                        application handled on your behalf, and finally the installation itself, carried out by a fully
                        qualified and insured team. LVP Renewables oversees the entire process from first call to
                        switch-on.
                    </p>
                </div>
            </div>
        </div>

        <script>
            // Improved FAQ Accordion - Only one open at a time
            (function () {
                const allFaqItems = document.querySelectorAll('.faq-grid .faq-item');

                // Initialize - close all FAQs
                allFaqItems.forEach(item => {
                    const answer = item.querySelector('p');
                    if (answer) {
                        answer.style.display = 'none';
                        answer.style.maxHeight = '0';
                        answer.style.overflow = 'hidden';
                        answer.style.transition = 'max-height 0.4s ease, opacity 0.3s ease';
                        answer.style.opacity = '0';
                    }
                });

                // Add click handler to each FAQ
                allFaqItems.forEach(clickedItem => {
                    clickedItem.addEventListener('click', function () {
                        const clickedAnswer = this.querySelector('p');
                        const clickedIcon = this.querySelector('.fa-chevron-down');
                        const isCurrentlyOpen = clickedAnswer.style.display === 'block';

                        // Close all other FAQs
                        allFaqItems.forEach(otherItem => {
                            if (otherItem !== clickedItem) {
                                const otherAnswer = otherItem.querySelector('p');
                                const otherIcon = otherItem.querySelector('.fa-chevron-down');

                                if (otherAnswer) {
                                    otherAnswer.style.maxHeight = '0';
                                    otherAnswer.style.opacity = '0';
                                    setTimeout(() => {
                                        otherAnswer.style.display = 'none';
                                    }, 300);
                                }
                                if (otherIcon) {
                                    otherIcon.style.transform = 'rotate(0deg)';
                                }
                            }
                        });

                        // Toggle clicked FAQ
                        if (isCurrentlyOpen) {
                            // Close clicked item
                            clickedAnswer.style.maxHeight = '0';
                            clickedAnswer.style.opacity = '0';
                            clickedIcon.style.transform = 'rotate(0deg)';
                            setTimeout(() => {
                                clickedAnswer.style.display = 'none';
                            }, 300);
                        } else {
                            // Open clicked item
                            clickedAnswer.style.display = 'block';
                            setTimeout(() => {
                                clickedAnswer.style.maxHeight = clickedAnswer.scrollHeight + 'px';
                                clickedAnswer.style.opacity = '1';
                            }, 10);
                            clickedIcon.style.transform = 'rotate(180deg)';
                        }
                    });
                });
            })();
        </script>
    </section>

    <!-- Latest Blog Section -->
    <section class="blog-section">
        <div class="header-center">
            <p class="small-label">News & Updates</p>
            <h2>Latest From Our Blog</h2>
            <p class="sub-desc">Stay updated with the latest trends, tips, and news in the world of solar energy.</p>
        </div>

        <div class="blog-grid">
            <?php
            try {
                $latestSql = "SELECT p.title, p.slug, p.excerpt, p.featured_image, p.image_alt_text, p.created_at, p.author, c.name as category_name 
                              FROM blog_posts p 
                              LEFT JOIN blog_categories c ON p.category_id = c.id 
                              WHERE p.status = 'Published' 
                              ORDER BY p.created_at DESC, p.id DESC 
                              LIMIT 3";
                $latestPosts = $pdo->query($latestSql)->fetchAll(PDO::FETCH_ASSOC);

                if (count($latestPosts) > 0) {
                    foreach ($latestPosts as $post) {
                        $dateDay = date('d', strtotime($post['created_at']));
                        $dateMonth = date('M', strtotime($post['created_at']));
                        $imageSrc = !empty($post['featured_image']) ? $post['featured_image'] : 'https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777529490/LVP/img-lvp_logo.png';
                        // Limit excerpt
                        $excerpt = strlen($post['excerpt']) > 120 ? substr($post['excerpt'], 0, 120) . '...' : $post['excerpt'];
                        ?>
                        <!-- Blog Card -->
                        <div class="blog-card">
                            <div class="blog-img-wrapper">
                                <a href="<?= $post['slug'] ?>">
                                    <img src="<?= $imageSrc ?>"
                                        alt="<?= htmlspecialchars(!empty($post['image_alt_text']) ? $post['image_alt_text'] : $post['title']) ?>"
                                        onerror="this.src='https://res.cloudinary.com/dc9kw1i5z/image/upload/f_auto,q_auto/v1777448378/LVP/lvp_logo_tai2ku.png'">
                                </a>
                                <div class="blog-date">
                                    <span class="day">
                                        <?= $dateDay ?>
                                    </span>
                                    <span class="month">
                                        <?= $dateMonth ?>
                                    </span>
                                </div>
                            </div>
                            <div class="blog-content">
                                <div class="blog-meta">
                                    <span><i class="fa-regular fa-user"></i>
                                        <?= htmlspecialchars($post['author'] ?: 'Admin') ?>
                                    </span>
                                    <span><i class="fa-regular fa-folder"></i>
                                        <?= htmlspecialchars($post['category_name'] ?: 'General') ?>
                                    </span>
                                </div>
                                <h3><a href="<?= $post['slug'] ?>">
                                        <?= htmlspecialchars($post['title']) ?>
                                    </a></h3>
                                <p>
                                    <?= htmlspecialchars($excerpt) ?>
                                </p>
                                <a href="<?= $post['slug'] ?>" class="read-more-link">Read More <i
                                        class="fa-solid fa-arrow-right"></i></a>
                            </div>
                        </div>
                        <?php
                    }
                } else {
                    echo '<p style="text-align:center; width:100%; color:#666;">No recent news available.</p>';
                }
            } catch (PDOException $e) {
                echo '<p>Error loading news.</p>';
            }
            ?>
        </div>
    </section>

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

            <!-- Col 2: Quick Links -->
            <div class="footer-col">
                <h3>Quick Links</h3>
                <ul class="footer-links-list">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="our-products">Our Products</a></li>
                    <li><a href="contact">Contact Us</a></li>
                    <li><a href="terms-and-conditions">Terms and Conditions</a></li>
                    <li><a href="privacy-policy">Privacy Policy</a></li>
                </ul>
            </div>

            <!-- Col 3: Contact Info -->
            <div class="footer-col">
                <h3>Contact Us</h3>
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

            <!-- Col 4: Our Solutions (Replaced Newsletter) -->
            <div class="footer-col">
                <h3>Our Solutions</h3>
                <ul class="footer-links-list">
                    <li><a href="residential-solar-pv-grant">Residential Solar</a></li>
                    <li><a href="commercial-solar-pv-panels">Commercial Solar</a></li>
                    <li><a href="hot-water">Thermodynamic Hot Water</a></li>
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


    <script src="assets/js/script.js?v=<?php echo filemtime('assets/js/script.js'); ?>" defer></script>

</body>

</html>