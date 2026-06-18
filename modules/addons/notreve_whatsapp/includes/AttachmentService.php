<?php

namespace NotreveWhatsapp;

class AttachmentService
{
    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
    private const MAX_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB default

    /**
     * Validate and return metadata for a local file.
     * Returns null if the file is invalid or not found.
     */
    public static function prepare(string $filePath, ?int $maxBytes = null): ?array
    {
        if (empty($filePath) || !file_exists($filePath) || !is_readable($filePath)) {
            return null;
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        $size  = filesize($filePath);
        $limit = $maxBytes ?? self::MAX_SIZE_BYTES;

        if ($size > $limit) {
            return null;
        }

        return [
            'path'      => $filePath,
            'name'      => basename($filePath),
            'extension' => $ext,
            'size'      => $size,
            'mime'      => self::getMime($ext),
        ];
    }

    private static function getMime(string $ext): string
    {
        $map = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        return $map[$ext] ?? 'application/octet-stream';
    }
}
