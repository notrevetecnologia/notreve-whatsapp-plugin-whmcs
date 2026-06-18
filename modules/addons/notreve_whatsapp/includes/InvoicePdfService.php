<?php

namespace NotreveWhatsapp;

class InvoicePdfService
{
    /**
     * Attempt to locate or generate a PDF for the given invoice ID.
     * Returns the local file path or null if unavailable.
     *
     * WHMCS does not expose a stable public API for programmatic PDF generation
     * in all versions. This service provides a best-effort approach.
     * Adjust per your WHMCS version and configuration.
     */
    public static function getPath(int $invoiceId): ?string
    {
        // Attempt 1: Check if a pre-generated PDF exists in a known path
        $whmcsRoot = self::detectWhmcsRoot();

        if ($whmcsRoot) {
            $candidates = [
                $whmcsRoot . '/dl/invoices/invoice_' . $invoiceId . '.pdf',
                $whmcsRoot . '/downloads/invoice_' . $invoiceId . '.pdf',
            ];

            foreach ($candidates as $path) {
                if (file_exists($path) && is_readable($path)) {
                    return $path;
                }
            }
        }

        // Attempt 2: Use WHMCS internal PDF generation if available
        // Note: This depends on WHMCS version and may not be available in all installs.
        // Uncomment and adapt when WHMCS PDF functions are confirmed available.
        //
        // try {
        //     $pdf = generateInvoicePDF($invoiceId);
        //     if ($pdf) {
        //         $tmpPath = sys_get_temp_dir() . '/notreve_inv_' . $invoiceId . '_' . time() . '.pdf';
        //         file_put_contents($tmpPath, $pdf);
        //         return $tmpPath;
        //     }
        // } catch (\Throwable $e) {
        //     LogService::debug('InvoicePdfService error for invoice ' . $invoiceId . ': ' . $e->getMessage());
        // }

        LogService::debug('InvoicePdfService: PDF not available for invoice ' . $invoiceId);
        return null;
    }

    private static function detectWhmcsRoot(): ?string
    {
        // Walk up from this file's location to find WHMCS root
        $dir = dirname(__FILE__, 5); // notreve_whatsapp/includes -> ... -> whmcs root
        if (file_exists($dir . '/configuration.php')) {
            return rtrim($dir, '/');
        }
        return null;
    }
}
