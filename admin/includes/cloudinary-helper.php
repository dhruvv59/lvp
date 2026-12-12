<?php

function lvp_cloudinary_is_configured(): bool
{
    return defined('CLOUDINARY_CLOUD_NAME')
        && defined('CLOUDINARY_API_KEY')
        && defined('CLOUDINARY_API_SECRET')
        && defined('CLOUDINARY_UPLOAD_FOLDER')
        && CLOUDINARY_CLOUD_NAME !== ''
        && CLOUDINARY_API_KEY !== ''
        && CLOUDINARY_API_SECRET !== ''
        && CLOUDINARY_UPLOAD_FOLDER !== '';
}

function lvp_cloudinary_bootstrap(): bool
{
    static $bootstrapped = false;

    if ($bootstrapped) {
        return true;
    }

    if (!lvp_cloudinary_is_configured()) {
        return false;
    }

    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
    }

    if (!class_exists('\\Cloudinary\\Configuration\\Configuration')) {
        return false;
    }

    \Cloudinary\Configuration\Configuration::instance([
        'cloud' => [
            'cloud_name' => CLOUDINARY_CLOUD_NAME,
            'api_key' => CLOUDINARY_API_KEY,
            'api_secret' => CLOUDINARY_API_SECRET,
        ],
        'url' => [
            'secure' => true,
        ],
    ]);

    $bootstrapped = true;
    return true;
}

function lvp_cloudinary()
{
    if (!lvp_cloudinary_bootstrap() || !class_exists('\\Cloudinary\\Cloudinary')) {
        return null;
    }

    return new \Cloudinary\Cloudinary();
}

function lvp_cloudinary_upload_local_file(string $localPath, array $options = [])
{
    if (!lvp_cloudinary_bootstrap() || !class_exists('\\Cloudinary\\Api\\Upload\\UploadApi')) {
        return null;
    }

    $resolvedPath = realpath($localPath);
    if ($resolvedPath === false || !is_file($resolvedPath)) {
        return null;
    }

    $defaultOptions = [
        'folder' => CLOUDINARY_UPLOAD_FOLDER,
        'resource_type' => 'auto',
        'overwrite' => true,
        'unique_filename' => true,
        'use_filename' => true,
    ];

    $uploadOptions = array_merge($defaultOptions, $options);

    try {
        $uploader = new \Cloudinary\Api\Upload\UploadApi();
        return $uploader->upload($resolvedPath, $uploadOptions);
    } catch (Throwable $e) {
        error_log('Cloudinary upload failed: ' . $e->getMessage());
        return null;
    }
}
