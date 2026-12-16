<?php
declare(strict_types=1);

function db(): PDO
{
    // Tái sử dụng một kết nối trong mỗi request thay vì mở mới ở từng câu truy vấn.
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    // Cập nhật các thông số này cho cơ sở dữ liệu MySQL/MariaDB cục bộ của bạn.
    $config = [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'final_course',
        'username' => 'root',
        'password' => '',
    ];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['name']
    );

    $connection = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    return $connection;
}
