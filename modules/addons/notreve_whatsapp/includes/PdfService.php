<?php

namespace NotreveWhatsapp;

/**
 * Generates a temporary PDF for a WHMCS invoice using WHMCS's bundled TCPDF.
 * The caller is responsible for deleting the returned temp file after use.
 */
class PdfService
{
    /**
     * Generate a PDF for the given invoice ID.
     * Returns the absolute path to a temp file, or null if generation fails.
     */
    public static function invoicePdf(int $invoiceId): ?string
    {
        if (!function_exists('localAPI')) {
            return null;
        }

        $data = localAPI('GetInvoice', ['invoiceid' => $invoiceId]);
        if (($data['result'] ?? '') !== 'success') {
            LogService::debug('PdfService: GetInvoice failed for #' . $invoiceId);
            return null;
        }

        if (!self::loadTcpdf()) {
            LogService::debug('PdfService: TCPDF not found');
            return null;
        }

        return self::generate($data, $invoiceId);
    }

    private static function loadTcpdf(): bool
    {
        if (class_exists('TCPDF')) {
            return true;
        }

        $root = defined('ROOTDIR') ? ROOTDIR : '';
        $candidates = [
            $root . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            $root . '/includes/tcpdf/tcpdf.php',
            $root . '/vendor/tcpdf/tcpdf/tcpdf.php',
        ];

        foreach ($candidates as $path) {
            if ($path && file_exists($path)) {
                require_once $path;
                if (class_exists('TCPDF')) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function generate(array $data, int $invoiceId): ?string
    {
        try {
            $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetCreator('Notreve WhatsApp');
            $pdf->SetTitle('Fatura #' . $invoiceId);
            $pdf->SetAuthor('Notreve');
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(15, 15, 15);
            $pdf->SetAutoPageBreak(true, 15);
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->writeHTML(self::buildHtml($data), true, false, true, false, '');

            self::addInvoiceLinkSection($pdf, $invoiceId);

            $tmpPath = sys_get_temp_dir() . '/nw_inv_' . $invoiceId . '_' . uniqid() . '.pdf';
            $pdf->Output($tmpPath, 'F');

            return file_exists($tmpPath) ? $tmpPath : null;
        } catch (\Throwable $e) {
            LogService::debug('PdfService generate error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Adds a QR code of the invoice URL so the client can scan and pay
     * via whichever payment method is configured in WHMCS (boleto, PIX gateway, card, etc.).
     */
    private static function addInvoiceLinkSection(\TCPDF $pdf, int $invoiceId): void
    {
        $url = TemplateParser::getInvoiceUrl($invoiceId);
        if (!$url || !method_exists($pdf, 'write2DBarcode')) {
            return;
        }

        $y = $pdf->GetY() + 10;
        if ($y > 235) {
            $pdf->AddPage();
            $y = 15;
        }

        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->SetXY(15, $y);
        $pdf->Cell(0, 8, 'Acesse para efetuar o pagamento', 0, 1, 'L');

        $y = $pdf->GetY() + 2;

        $style = ['border' => false, 'padding' => 2, 'fgcolor' => [0, 0, 0], 'bgcolor' => [255, 255, 255]];
        $pdf->write2DBarcode($url, 'QRCODE,M', 15, $y, 40, 40, $style, 'N');

        $pdf->SetFont('dejavusans', '', 9);
        $pdf->SetXY(62, $y + 8);
        $pdf->MultiCell(130, 6, $url, 0, 'L');

        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetXY(15, $y + 43);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->Cell(0, 5, 'Escaneie o QR Code com a camera do celular para acessar e pagar sua fatura.', 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);
    }

    private static function buildHtml(array $data): string
    {
        $e = function ($s): string {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };

        $firstName   = $data['firstname']   ?? '';
        $lastName    = $data['lastname']    ?? '';
        $companyName = $data['companyname'] ?? '';
        $email       = $data['email']       ?? '';
        $address1    = $data['address1']    ?? '';
        $city        = $data['city']        ?? '';
        $invoiceId   = $data['invoiceid']   ?? '';
        $date        = $data['date']        ?? '';
        $dueDate     = $data['duedate']     ?? '';
        $subtotal    = $data['subtotal']    ?? '';
        $tax         = $data['tax']         ?? '';
        $total       = $data['total']       ?? '';
        $status      = $data['status']      ?? '';

        $clientName = trim($firstName . ' ' . $lastName);
        if ($companyName) {
            $clientName .= ($clientName ? ' — ' : '') . $companyName;
        }

        // Normalise items: single item comes as assoc, multiple as indexed array
        $items = $data['items']['item'] ?? [];
        if (!empty($items) && isset($items['description'])) {
            $items = [$items];
        }

        $rows = '';
        foreach ($items as $item) {
            $rows .= '<tr>
                <td style="padding:5px 8px;">' . $e($item['description'] ?? '') . '</td>
                <td style="padding:5px 8px;text-align:right;">R$ ' . $e($item['amount'] ?? '0.00') . '</td>
            </tr>';
        }

        $taxRow = ($tax && $tax !== '0.00')
            ? '<tr><td style="text-align:right;padding:4px 8px;">Impostos:</td><td style="text-align:right;padding:4px 8px;">R$ ' . $e($tax) . '</td></tr>'
            : '';

        return '
<div style="font-family:DejaVu Sans,sans-serif;">
    <h2 style="color:#333;border-bottom:2px solid #ddd;padding-bottom:6px;">
        Fatura #' . $e((string)$invoiceId) . '
        <span style="font-size:11px;color:#888;float:right;">' . $e($status) . '</span>
    </h2>

    <table style="width:100%;margin-bottom:16px;" cellpadding="3">
        <tr><td style="width:120px;color:#666;">Cliente:</td><td><strong>' . $e($clientName) . '</strong></td></tr>
        ' . ($email ? '<tr><td style="color:#666;">E-mail:</td><td>' . $e($email) . '</td></tr>' : '') . '
        ' . ($address1 ? '<tr><td style="color:#666;">Endereço:</td><td>' . $e($address1) . ($city ? ', ' . $e($city) : '') . '</td></tr>' : '') . '
        <tr><td style="color:#666;">Data:</td><td>' . $e($date) . '</td></tr>
        <tr><td style="color:#666;">Vencimento:</td><td>' . $e($dueDate) . '</td></tr>
    </table>

    <table border="1" cellpadding="0" cellspacing="0"
           style="width:100%;border-collapse:collapse;border-color:#ddd;">
        <thead>
            <tr style="background:#f5f5f5;">
                <th style="padding:6px 8px;text-align:left;">Descrição</th>
                <th style="padding:6px 8px;text-align:right;width:110px;">Valor</th>
            </tr>
        </thead>
        <tbody>' . $rows . '</tbody>
        <tfoot>
            <tr style="border-top:2px solid #ddd;">
                <td style="text-align:right;padding:4px 8px;color:#666;">Subtotal:</td>
                <td style="text-align:right;padding:4px 8px;">R$ ' . $e($subtotal) . '</td>
            </tr>
            ' . $taxRow . '
            <tr style="background:#f5f5f5;">
                <td style="text-align:right;padding:6px 8px;"><strong>Total:</strong></td>
                <td style="text-align:right;padding:6px 8px;"><strong>R$ ' . $e($total) . '</strong></td>
            </tr>
        </tfoot>
    </table>
</div>';
    }
}
