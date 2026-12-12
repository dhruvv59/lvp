<aside class="sidebar">
    <div class="sidebar-header">
        <a href="index.php">
            <img src="https://res.cloudinary.com/dc9kw1i5z/image/upload/v1777529634/LVP/img-lvp_logo.png" alt="LVP Admin" class="sidebar-logo">
        </a>
    </div>

    <ul class="sidebar-menu">
        <?php
        $currentPage = (string)($_GET['page'] ?? '');

        $canDashboard = has_permission('dashboard.view');
        $canLeads = has_permission('leads.view');
        $canInquiries = has_permission('inquiries.view');
        $canLeadsDelivery = has_permission('leads_delivery.view');
        $canMedia = has_permission('media.view');
        $canBlog = has_permission('blog.view');
        $canSeoAudit = has_permission('seo_audit.view');
        $canBlogPerformance = has_permission('blog.performance.view');
        $canVisitorAnalytics = has_permission('visitor_analytics.view');
        $canCategories = has_permission('categories.view');
        $canTestimonials = has_permission('testimonials.manage');
        $canScripts = has_permission('scripts.manage');
        $canSystemLogs = has_permission('system.logs.view');
        $canSettings = has_permission('settings.manage');
        $canAdminsManage = has_permission('admins.manage');
        $canMarketingAudit = has_permission('marketing.audit.view') && is_super_admin();
        ?>

        <?php if ($canDashboard): ?>
            <div class="menu-label">Main</div>
            <li class="menu-item">
                <a href="index.php?page=dashboard" class="menu-link <?= ($currentPage === '' || $currentPage === 'dashboard') ? 'active' : '' ?>">
                    <i class="fa-solid fa-gauge-high"></i> Dashboard
                </a>
            </li>
            <li class="menu-item">
                <a href="index.php?page=notifications" class="menu-link <?= ($currentPage === 'notifications') ? 'active' : '' ?>">
                    <i class="fa-solid fa-bell"></i> Notifications
                </a>
            </li>
        <?php endif; ?>

        <?php if ($canLeads || $canInquiries || $canLeadsDelivery): ?>
            <div class="menu-label">CRM & Leads</div>
            <?php if ($canLeads): ?>
                <li class="menu-item">
                    <a href="index.php?page=leads" class="menu-link <?= ($currentPage === 'leads') ? 'active' : '' ?>">
                        <i class="fa-solid fa-file-invoice"></i> Quote Requests
                        <?php
                        try {
                            $newCount = $pdo->query("SELECT COUNT(*) FROM quote_requests WHERE status = 'New'")->fetchColumn();
                            if ($newCount > 0) {
                                echo "<span style='background:#ef4444;color:white;border-radius:999px;font-size:0.7rem;padding:1px 7px;margin-left:auto;font-weight:700;'>" . (int)$newCount . "</span>";
                            }
                        } catch (Exception $e) {}
                        ?>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=lead-duplicates" class="menu-link <?= ($currentPage === 'lead-duplicates') ? 'active' : '' ?>">
                        <i class="fa-solid fa-clone"></i> Duplicate leads
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=failed-leads" class="menu-link <?= ($currentPage === 'failed-leads') ? 'active' : '' ?>">
                        <i class="fa-solid fa-triangle-exclamation"></i> Failed Leads
                        <?php
                        try {
                            $failedCount = $pdo->query("SELECT COUNT(*) FROM chatbot_leads WHERE db_status = 'success' AND (email_status = 'failed' OR api_status = 'failed')")->fetchColumn();
                            if ($failedCount > 0) {
                                echo "<span style='background:#ef4444;color:white;border-radius:999px;font-size:0.7rem;padding:1px 7px;margin-left:auto;font-weight:700;'>" . (int)$failedCount . "</span>";
                            }
                        } catch (Exception $e) {}
                        ?>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($canInquiries): ?>
                <li class="menu-item">
                    <a href="index.php?page=inquiries" class="menu-link <?= ($currentPage === 'inquiries') ? 'active' : '' ?>">
                        <i class="fa-solid fa-envelope"></i> Inquiries
                        <?php
                        try {
                            $unreadContact = (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE is_read = 0")->fetchColumn();
                            $unreadProduct = (int)$pdo->query("SELECT COUNT(*) FROM product_queries WHERE is_read = 0")->fetchColumn();
                            $unreadCount = $unreadContact + $unreadProduct;
                            if ($unreadCount > 0) {
                                echo "<span style='background:#f59e0b;color:white;border-radius:999px;font-size:0.7rem;padding:1px 7px;margin-left:auto;font-weight:700;'>" . $unreadCount . "</span>";
                            }
                        } catch (Exception $e) {}
                        ?>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($canLeadsDelivery): ?>
                <li class="menu-item">
                    <a href="index.php?page=leads-dashboard" class="menu-link <?= ($currentPage === 'leads-dashboard') ? 'active' : '' ?>">
                        <i class="fa-solid fa-circle-nodes"></i> Leads Delivery
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=leads-report" class="menu-link <?= ($currentPage === 'leads-report') ? 'active' : '' ?>">
                        <i class="fa-solid fa-chart-column"></i> Leads Report
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=lead-sources" class="menu-link <?= ($currentPage === 'lead-sources') ? 'active' : '' ?>">
                        <i class="fa-solid fa-map-location-dot"></i> Lead Sources
                    </a>
                </li>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($canMedia || $canBlog || $canScripts || $canSeoAudit || $canBlogPerformance || $canCategories || $canTestimonials || $canVisitorAnalytics): ?>
            <div class="menu-label">Content (CMS)</div>
            <?php if ($canMedia): ?>
                <li class="menu-item">
                    <a href="index.php?page=media" class="menu-link <?= ($currentPage === 'media') ? 'active' : '' ?>">
                        <i class="fa-regular fa-image"></i> Media Library
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canBlog): ?>
                <li class="menu-item">
                    <a href="index.php?page=blog" class="menu-link <?= ($currentPage === 'blog' || $currentPage === 'blog-edit') ? 'active' : '' ?>">
                        <i class="fa-solid fa-pen-nib"></i> Blog Posts
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canScripts): ?>
                <li class="menu-item">
                    <a href="index.php?page=scripts" class="menu-link <?= ($currentPage === 'scripts') ? 'active' : '' ?>">
                        <i class="fa-solid fa-code"></i> Script Manager
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canSeoAudit): ?>
                <li class="menu-item">
                    <a href="index.php?page=seo-audit" class="menu-link <?= ($currentPage === 'seo-audit') ? 'active' : '' ?>">
                        <i class="fa-solid fa-magnifying-glass-chart"></i> SEO Audit
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canBlogPerformance): ?>
                <li class="menu-item">
                    <a href="index.php?page=blog-performance" class="menu-link <?= ($currentPage === 'blog-performance') ? 'active' : '' ?>">
                        <i class="fa-solid fa-chart-line"></i> Blog Performance
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canVisitorAnalytics): ?>
                <li class="menu-item">
                    <a href="index.php?page=visitor-analytics" class="menu-link <?= ($currentPage === 'visitor-analytics') ? 'active' : '' ?>">
                        <i class="fa-solid fa-users-viewfinder"></i> Visitor Analytics
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canCategories): ?>
                <li class="menu-item">
                    <a href="index.php?page=categories" class="menu-link <?= ($currentPage === 'categories') ? 'active' : '' ?>">
                        <i class="fa-solid fa-folder-tree"></i> Categories
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canTestimonials): ?>
                <li class="menu-item">
                    <a href="index.php?page=testimonials" class="menu-link <?= ($currentPage === 'testimonials') ? 'active' : '' ?>">
                        <i class="fa-solid fa-star"></i> Testimonials
                    </a>
                </li>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($canSystemLogs || $canSettings || $canAdminsManage || $canMarketingAudit): ?>
            <div class="menu-label">System</div>
            <?php if ($canSystemLogs): ?>
                <li class="menu-item">
                    <a href="index.php?page=login-history" class="menu-link <?= ($currentPage === 'login-history') ? 'active' : '' ?>">
                        <i class="fa-solid fa-clock-rotate-left"></i> Login History
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=activity-log" class="menu-link <?= ($currentPage === 'activity-log') ? 'active' : '' ?>">
                        <i class="fa-solid fa-clipboard-list"></i> Activity Log
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=enterpryze-logs" class="menu-link <?= ($currentPage === 'enterpryze-logs') ? 'active' : '' ?>">
                        <i class="fa-solid fa-file-lines"></i> Enterpryze Logs
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=auth-security" class="menu-link <?= ($currentPage === 'auth-security') ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-lock"></i> Auth Security
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canSettings): ?>
                <li class="menu-item">
                    <a href="index.php?page=settings" class="menu-link <?= ($currentPage === 'settings') ? 'active' : '' ?>">
                        <i class="fa-solid fa-gear"></i> Settings
                    </a>
                </li>
                <li class="menu-item">
                    <a href="index.php?page=ai-settings" class="menu-link <?= ($currentPage === 'ai-settings') ? 'active' : '' ?>">
                        <i class="fa-solid fa-robot"></i> AI Settings
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canAdminsManage): ?>
                <li class="menu-item">
                    <a href="index.php?page=admin-users" class="menu-link <?= ($currentPage === 'admin-users') ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-shield"></i> Admin Users
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($canMarketingAudit): ?>
                <li class="menu-item">
                    <a href="index.php?page=marketing-uploads" class="menu-link <?= ($currentPage === 'marketing-uploads') ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-pen"></i> Marketing Uploads
                    </a>
                </li>
            <?php endif; ?>
        <?php endif; ?>

        <li class="menu-item">
            <a href="logout.php" class="menu-link" style="color: #ef4444;">
                <i class="fa-solid fa-arrow-right-from-bracket" style="color: #ef4444;"></i> Logout
            </a>
        </li>
    </ul>
</aside>
