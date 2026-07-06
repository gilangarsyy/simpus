<?php

if (!function_exists('table_exists')) {
    function table_exists(mysqli $koneksi, string $table): bool
    {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
        );
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 's', $table);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
        mysqli_stmt_close($stmt);
        return $exists;
    }
}

if (!function_exists('fetch_all')) {
    function fetch_all(mysqli $koneksi, string $sql, string $types = '', ...$params): array
    {
        $stmt = mysqli_prepare($koneksi, $sql);
        if (!$stmt) return [];
        
        if ($types !== '' && !empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $rows = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $rows[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('fetch_scalar')) {
    function fetch_scalar(mysqli $koneksi, string $sql, string $types = '', ...$params)
    {
        $stmt = mysqli_prepare($koneksi, $sql);
        if (!$stmt) return null;
        
        if ($types !== '' && !empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_row($result);
        mysqli_stmt_close($stmt);
        
        return $row[0] ?? null;
    }
}

