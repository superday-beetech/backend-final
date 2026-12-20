<?php

declare(strict_types=1);

namespace Modules\Master\Libraries;

use Picqer\Barcode\Renderers\PngRenderer;
use Picqer\Barcode\Types\TypeCode128;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

/**
 * Flow renderer for the row/column receipt designer schema.
 * Keeps the designer JSON as the source of truth instead of requiring a second
 * absolute-positioned elements schema.
 */
final class ReceiptLayoutRenderer
{
    public function render(array $paper, array $rows, array $data = []): string
    {
        $width = max(30, min(300, (float) ($paper['width'] ?? 80)));
        $padding = max(0, min(15, (float) ($paper['padding'] ?? 3)));
        $html = '<div class="acn-receipt" style="box-sizing:border-box;width:' . $width . 'mm;padding:' . $padding . 'mm;background:#fff;color:#111;font:10pt/1.3 Arial,sans-serif;overflow-wrap:anywhere;">';
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $columns = is_array($row['columns'] ?? null) ? $row['columns'] : [];
            if ($columns === []) continue;
            $html .= '<div style="display:table;width:100%;table-layout:fixed;margin-bottom:2mm;">';
            foreach ($columns as $column) {
                $html .= '<div style="display:table-cell;vertical-align:top;padding-right:2mm;overflow-wrap:anywhere;">';
                foreach (($column['blocks'] ?? []) as $block) {
                    if (is_array($block)) $html .= $this->renderBlock($block, $data);
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        return $html . '</div>';
    }

    private function renderBlock(array $block, array $data): string
    {
        $type = (string) ($block['type'] ?? 'text');
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];
        $align = in_array(($props['align'] ?? 'left'), ['left', 'center', 'right'], true) ? $props['align'] : 'left';
        $fontSize = max(7, min(36, (float) ($props['fontSize'] ?? 13)));
        $weight = !empty($props['bold']) ? '700' : '400';
        $fontFamily = strtolower(trim((string) ($props['fontFamily'] ?? 'monospace')));
        $fontFamilies = [
            'monospace' => 'monospace',
            'sans-serif' => 'Arial, Helvetica, sans-serif',
            'serif' => 'Georgia, "Times New Roman", serif',
            'cursive' => 'cursive',
        ];
        $fontFamilyCss = $fontFamilies[$fontFamily] ?? $fontFamilies['monospace'];
        $style = 'text-align:' . $align . ';font-family:' . $fontFamilyCss . ';font-size:' . $fontSize . 'px;font-weight:' . $weight . ';white-space:pre-wrap;overflow-wrap:anywhere;';
        $sale = is_array($data['sale'] ?? null) ? $data['sale'] : [];
        $items = is_array($sale['items'] ?? null) ? $sale['items'] : (is_array($data['items'] ?? null) ? $data['items'] : []);

        switch ($type) {
            case 'company':
                $value = (string) ($props['text'] ?? $data['company']['name'] ?? $data['workspace'] ?? 'ACN');
                return '<div style="' . $style . '">' . esc($value) . '</div>';
            case 'text':
                return '<div style="' . $style . '">' . esc((string) ($props['text'] ?? $block['label'] ?? '')) . '</div>';
            case 'logo':
                $url = trim((string) ($props['url'] ?? ''));
                return $url === '' ? '' : '<div style="text-align:' . $align . ';"><img src="' . esc($url) . '" alt="Logo" style="max-width:100%;max-height:18mm;object-fit:contain;"></div>';
            case 'divider':
                $border = in_array(($props['style'] ?? 'solid'), ['solid', 'dashed', 'dotted', 'double'], true) ? $props['style'] : 'solid';
                return '<hr style="border:0;border-top:.3mm ' . $border . ' #111;margin:2mm 0;">';
            case 'spacer':
                $height = max(0, min(50, (float) ($props['height'] ?? 12)));
                return '<div style="height:' . $height . 'px;"></div>';
            case 'sale_info':
                return '<div style="' . $style . '">' . $this->pairs([
                    'No. Transaksi' => $sale['sale_number'] ?? '-',
                    'Tanggal' => $sale['sale_date'] ?? $sale['created_at'] ?? '-',
                    'Kasir' => $sale['cashier_name'] ?? $data['cashier']['name'] ?? '-',
                    'Shift' => $sale['cashier_shift_number'] ?? '-',
                ]) . '</div>';
            case 'customer':
                return '<div style="' . $style . '">' . $this->pairs(['Pelanggan' => $sale['customer_name'] ?? 'Umum']) . '</div>';
            case 'items_table':
                $html = '<div style="' . $style . '"><div style="display:grid;gap:2mm;">';
                foreach ($items as $item) {
                    $name = (string) ($item['product_name'] ?? ('Produk #' . ($item['product_id'] ?? '')));
                    $qty = (string) ($item['quantity'] ?? 0);
                    $unit = (string) ($item['unit_abbreviation'] ?? $item['unit_name'] ?? '');
                    $price = $this->money($item['unit_price'] ?? 0);
                    $subtotal = $this->money($item['subtotal'] ?? 0);
                    $html .= '<div><strong>' . esc($name) . '</strong><table style="width:100%;border-collapse:collapse;"><tr><td>' . esc(trim($qty . ' ' . $unit) . ' × ' . $price) . '</td><td style="text-align:right;font-weight:bold;">' . esc($subtotal) . '</td></tr></table>';
                    if ((float) ($item['discount_amount'] ?? 0) > 0) $html .= '<small>Diskon item: -' . esc($this->money($item['discount_amount'])) . '</small>';
                    if (!empty($item['notes'])) $html .= '<small>' . esc((string) $item['notes']) . '</small>';
                    $html .= '</div>';
                }
                return $html . '</div></div>';
            case 'totals':
                $totalRows = ['Subtotal' => $this->money($sale['subtotal'] ?? 0)];
                if ((float) ($sale['discount_amount'] ?? 0) > 0) $totalRows['Diskon'] = '-' . $this->money($sale['discount_amount']);
                foreach (($sale['additional_charges'] ?? []) as $charge) {
                    $totalRows[(string) ($charge['label'] ?? 'Biaya tambahan')] = $this->money($charge['amount'] ?? 0);
                }
                $totalRows['Pajak'] = $this->money($sale['tax_amount'] ?? 0);
                $html = $this->pairs($totalRows);
                $html .= '<table style="width:100%;border-collapse:collapse;border-top:.3mm dashed #111;padding-top:1.5mm;font-size:1.15em;font-weight:700;"><tr><td>TOTAL</td><td style="text-align:right;">' . esc($this->money($sale['total_amount'] ?? 0)) . '</td></tr></table>';
                $settlement = (string) ($sale['settlement_mode'] ?? 'paid');
                $method = (string) ($sale['payment_method'] ?? 'other');
                $methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'debit' => 'Kartu debit', 'credit' => 'Kartu kredit', 'other' => 'Lainnya'];
                $paymentRows = [
                    'Status' => $settlement === 'receivable' ? 'Piutang' : ($settlement === 'partial' ? 'Sebagian' : 'Lunas'),
                    'Metode' => $methodLabels[$method] ?? 'Lainnya',
                    'Dibayar' => $this->money($sale['paid_amount'] ?? 0),
                ];
                if ((float) ($sale['amount_received'] ?? 0) > (float) ($sale['paid_amount'] ?? 0)) $paymentRows['Uang diterima'] = $this->money($sale['amount_received']);
                if ((float) ($sale['change_amount'] ?? 0) > 0) $paymentRows['Kembalian'] = $this->money($sale['change_amount']);
                $balance = max(0, (float) ($sale['total_amount'] ?? 0) - (float) ($sale['paid_amount'] ?? 0));
                if ($balance > 0) $paymentRows['Sisa piutang'] = $this->money($balance);
                if (!empty($sale['reference_number'])) $paymentRows['Referensi'] = (string) $sale['reference_number'];
                return '<div style="' . $style . '">' . $html . $this->pairs($paymentRows) . '</div>';
            case 'barcode':
                $value = trim((string) ($props['value'] ?? ''));
                if ($value === '') $value = (string) ($sale['sale_number'] ?? '');
                return $this->barcode($value);
            case 'qr_code':
                $value = trim((string) ($props['value'] ?? ''));
                if ($value === '') $value = (string) ($sale['sale_number'] ?? '');
                return $this->qrCode($value);
            default:
                return '<div style="' . $style . '">' . esc((string) ($block['label'] ?? '')) . '</div>';
        }
    }

    private function barcode(string $value): string
    {
        if ($value === '') return '';
        try {
            $barcode = (new TypeCode128())->getBarcode($value);
            $png = (new PngRenderer())->render($barcode, (int) ($barcode->getWidth() * 2), 120);
            $uri = 'data:image/png;base64,' . base64_encode($png);
            return '<div style="text-align:center;padding:2mm 0;"><img src="' . $uri . '" alt="Barcode" style="max-width:100%;height:12mm;object-fit:contain;"></div>';
        } catch (\Throwable $e) {
            return '<div style="text-align:center;">' . esc($value) . '</div>';
        }
    }

    private function qrCode(string $value): string
    {
        if ($value === '') return '';
        try {
            $code = new QrCode($value, size: 240);
            $uri = (new PngWriter())->write($code)->getDataUri();
            return '<div style="text-align:center;padding:2mm 0;"><img src="' . $uri . '" alt="QR Code" style="width:22mm;height:22mm;"></div>';
        } catch (\Throwable $e) {
            return '<div style="text-align:center;">' . esc($value) . '</div>';
        }
    }

    private function pairs(array $pairs): string
    {
        $html = '<table style="width:100%;border-collapse:collapse;">';
        foreach ($pairs as $label => $value) {
            $html .= '<tr><td style="width:48%;vertical-align:top;">' . esc((string) $label) . '</td><td style="text-align:right;vertical-align:top;overflow-wrap:anywhere;">' . esc((string) $value) . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function money(mixed $value): string
    {
        return 'Rp ' . number_format((float) $value, 0, ',', '.');
    }
}
