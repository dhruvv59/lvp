<?php
/**
 * Visitor Tracking System
 * Tracks IP, Location, Bot Detection, Browser Info
 */

// Use existing configuration
if (file_exists(__DIR__ . '/admin/config.php')) {
    require_once __DIR__ . '/admin/config.php';
} elseif (file_exists(__DIR__ . '/../admin/config.php')) {
    require_once __DIR__ . '/../admin/config.php';
}

class VisitorTracker {
    private $pdo;
    private $visitorIP;
    private $userAgent;
    private $currentPage;
    
    public function __construct() {
        global $pdo;
        // Ensure we have a database connection
        if (!isset($pdo)) {
            try {
                $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                die("Database Connection Failed: " . $e->getMessage());
            }
        }
        $this->pdo = $pdo;
        $this->visitorIP = $this->getVisitorIP();
        
        // 🛡️ BLOCK CHECK: If IP is blocked, stop right here!
        if ($this->checkIfBlocked($this->visitorIP)) {
            header('HTTP/1.0 403 Forbidden');
            echo "<div style='text-align:center; margin-top:50px; font-family:sans-serif;'>";
            echo "<h1 style='color:red;'>403 Forbidden</h1>";
            echo "<p>Your IP Address has been blocked due to suspicious activity.</p>";
            echo "<p>Contact administrator if you believe this is a mistake.</p>";
            echo "</div>";
            exit;
        }

        $this->userAgent    = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $this->currentPage  = $_SERVER['REQUEST_URI']    ?? '/';
    }
    
    /**
     * ✅ FIX #2: Mask IP Address for GDPR compliance (Ireland/EU)
     * IPv4: Last octet replaced with 0  →  192.168.1.123 becomes 192.168.1.0
     * IPv6: Last 80 bits zeroed out     →  only first 48 bits kept
     */
    private function maskIpAddress(string $ip): string
    {
        // IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = '0';   // Remove last octet
            return implode('.', $parts);
        }

        // IPv6
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = inet_pton($ip);
            if ($bin !== false) {
                // Zero out last 10 bytes (80 bits) — keep only first 6 bytes
                $masked = substr($bin, 0, 6) . str_repeat("\x00", 10);
                return inet_ntop($masked) ?: $ip;
            }
        }

        return $ip; // Unknown format — return as-is
    }

    /**
     * Check if IP is in Blocklist
     */
    private function checkIfBlocked($ip) {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM blocked_ips WHERE ip_address = ?");
            $stmt->execute([$ip]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            return false; // Fail open if DB error
        }
    }
    
    /**
     * Get Real Visitor IP Address
     * આ function visitor નો real IP address મેળવે છે, proxy પાછળથી પણ
     */
    private function getVisitorIP() {
        $ipKeys = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER)) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, 
                        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Get Location from IP using ip-api.com (Free Service)
     * IP થી location details મેળવે છે - Country, City, Region વગેરે
     */
    private function getLocationFromIP($ip) {
        // For localhost testing
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return [
                'country' => 'Local',
                'countryCode' => 'LC',
                'region' => 'localhost',
                'regionName' => 'Localhost',
                'city' => 'localhost',
                'zip' => '000000',
                'lat' => 0,
                'lon' => 0,
                'timezone' => 'UTC',
                'isp' => 'Local ISP',
                'org' => 'Local Network',
                'as' => 'Local AS'
            ];
        }
        
        // Use ip-api.com free service
        $url = "http://ip-api.com/json/{$ip}?fields=status,message,country,countryCode,region,regionName,city,zip,lat,lon,timezone,isp,org,as,query";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        $response = curl_exec($ch);
        curl_close($ch);
        
        if ($response) {
            $data = json_decode($response, true);
            if ($data && $data['status'] === 'success') {
                return $data;
            }
        }
        
        // Fallback if API fails
        return [
            'country' => 'Unknown',
            'countryCode' => 'XX',
            'region' => 'Unknown',
            'regionName' => 'Unknown',
            'city' => 'Unknown',
            'zip' => '',
            'lat' => 0,
            'lon' => 0,
            'timezone' => '',
            'isp' => 'Unknown',
            'org' => 'Unknown',
            'as' => ''
        ];
    }
    
    /**
     * Detect if visitor is a Bot
     * Check કરે છે કે visitor bot છે કે human
     */
    private function isBot() {
        $botPatterns = [
            'bot', 'crawl', 'slurp', 'spider', 'mediapartners',
            'google', 'bing', 'yahoo', 'yandex', 'baidu',
            'facebook', 'twitter', 'whatsapp', 'telegram',
            'curl', 'wget', 'python', 'java', 'perl',
            'scraper', 'scanner', 'checker'
        ];
        
        $userAgent = strtolower($this->userAgent);
        
        foreach ($botPatterns as $pattern) {
            if (strpos($userAgent, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get Bot Name if it's a bot
     * જો bot હોય તો તેનું નામ આપે છે
     */
    private function getBotName() {
        if (!$this->isBot()) {
            return null;
        }
        
        $userAgent = strtolower($this->userAgent);
        
        $botNames = [
            'googlebot' => 'Googlebot',
            'bingbot' => 'Bingbot',
            'yahoo' => 'Yahoo Bot',
            'yandex' => 'Yandex Bot',
            'baidu' => 'Baidu Spider',
            'facebookexternalhit' => 'Facebook Bot',
            'twitterbot' => 'Twitter Bot',
            'whatsapp' => 'WhatsApp Bot',
            'telegrambot' => 'Telegram Bot',
            'slackbot' => 'Slack Bot',
            'linkedinbot' => 'LinkedIn Bot'
        ];
        
        foreach ($botNames as $pattern => $name) {
            if (strpos($userAgent, $pattern) !== false) {
                return $name;
            }
        }
        
        return 'Unknown Bot';
    }
    
    /**
     * Get Browser Information
     * Browser ની details - name, version વગેરે
     */
    private function getBrowserInfo() {
        $userAgent = $this->userAgent;
        $browser = 'Unknown';
        $version = '';
        
        // Detect browser
        if (preg_match('/MSIE/i', $userAgent) && !preg_match('/Opera/i', $userAgent)) {
            $browser = 'Internet Explorer';
        } elseif (preg_match('/Firefox/i', $userAgent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Chrome/i', $userAgent) && !preg_match('/Edge/i', $userAgent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Safari/i', $userAgent) && !preg_match('/Chrome/i', $userAgent)) {
            $browser = 'Safari';
        } elseif (preg_match('/Opera/i', $userAgent) || preg_match('/OPR/i', $userAgent)) {
            $browser = 'Opera';
        } elseif (preg_match('/Edge/i', $userAgent)) {
            $browser = 'Edge';
        }
        
        return $browser;
    }
    
    /**
     * Get Operating System
     * Operating system ની details
     */
    private function getOS() {
        $userAgent = $this->userAgent;
        $os = 'Unknown';
        
        if (preg_match('/windows|win32/i', $userAgent)) {
            $os = 'Windows';
        } elseif (preg_match('/macintosh|mac os x/i', $userAgent)) {
            $os = 'Mac OS';
        } elseif (preg_match('/linux/i', $userAgent)) {
            $os = 'Linux';
        } elseif (preg_match('/android/i', $userAgent)) {
            $os = 'Android';
        } elseif (preg_match('/iphone|ipad|ipod/i', $userAgent)) {
            $os = 'iOS';
        }
        
        return $os;
    }
    
    /**
     * Get Device Type
     * Device type - Mobile, Desktop, Tablet
     */
    private function getDeviceType() {
        $userAgent = $this->userAgent;
        
        if (preg_match('/(tablet|ipad|playbook)|(android(?!.*(mobi|opera mini)))/i', $userAgent)) {
            return 'Tablet';
        } elseif (preg_match('/(up.browser|up.link|mmp|symbian|smartphone|midp|wap|phone|android|iemobile)/i', $userAgent)) {
            return 'Mobile';
        } else {
            return 'Desktop';
        }
    }
    
    /**
     * Track Visitor - Main Function
     * આ main function છે જે visitor ની બધી details track કરે છે
     */
    public function track() {
        // Get location data (use real IP for geo lookup only — not stored)
        $location = $this->getLocationFromIP($this->visitorIP);
        
        // ✅ FIX #2: Mask IP before storing — GDPR compliant
        $storedIp = $this->maskIpAddress($this->visitorIP);

        // Get visitor details
        $isBot   = $this->isBot();
        $botName = $this->getBotName();
        $browser = $this->getBrowserInfo();
        $os      = $this->getOS();
        $device  = $this->getDeviceType();
        
        // Referrer
        $referrer = $_SERVER['HTTP_REFERER'] ?? 'Direct';
        
        // Store in database with masked IP
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO visitor_tracking (
                    ip_address, country, country_code, region, city, 
                    latitude, longitude, timezone, isp, 
                    is_bot, bot_name, browser, os, device_type,
                    user_agent, page_visited, referrer, visit_time
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $storedIp,                    // ← masked IP (GDPR safe)
                $location['country'],
                $location['countryCode'],
                $location['regionName'],
                $location['city'],
                $location['lat'],
                $location['lon'],
                $location['timezone'],
                $location['isp'],
                $isBot ? 1 : 0,
                $botName,
                $browser,
                $os,
                $device,
                $this->userAgent,
                $this->currentPage,
                $referrer
            ]);
            
            return true;
        } catch (PDOException $e) {
            // Silently fail or log error
            return false;
        }
    }
    
    /**
     * Get Statistics
     * visitors, bots વગેરે
     */
    public static function getStats() {
        global $pdo;
        
        // Ensure PDO connection
        if (!isset($pdo)) {
             try {
                $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                return [];
            }
        }
        
        $stats = [
            'total_visitors' => 0,
            'total_bots' => 0,
            'total_humans' => 0,
            'unique_ips' => 0,
            'countries' => []
        ];
        
        try {
            // Total visitors
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM visitor_tracking");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['total_visitors'] = $row['total'];
            
            // Total bots
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM visitor_tracking WHERE is_bot = 1");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['total_bots'] = $row['total'];
            
            // Total humans
            $stats['total_humans'] = $stats['total_visitors'] - $stats['total_bots'];
            
            // Unique IPs
            $stmt = $pdo->query("SELECT COUNT(DISTINCT ip_address) as total FROM visitor_tracking");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['unique_ips'] = $row['total'];
            
            // Top countries
            $stmt = $pdo->query("
                SELECT country, COUNT(*) as count 
                FROM visitor_tracking 
                GROUP BY country 
                ORDER BY count DESC 
                LIMIT 10
            ");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['countries'][] = $row;
            }
        } catch (PDOException $e) {
            // Error handling
        }
        
        return $stats;
    }
}

// Auto-track if this file is included

if (!defined('NO_AUTO_TRACK')) {
    $tracker = new VisitorTracker();
    $tracker->track();
}
?>
