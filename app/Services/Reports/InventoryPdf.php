<?php

namespace App\Services\Reports;

use App\Models\Company;
use Illuminate\Support\Facades\Storage;
use TCPDF;

final class InventoryPdf extends TCPDF
{
    private const WIDTH = 190;

    public function generate(?Company $company, string $title, array $filters, string $warehouse, string $user, array $data): string
    {
        $name = $company?->name ?? 'Todas las empresas';
        $this->SetCreator(config('app.name'));
        $this->SetAuthor($name);
        $this->SetTitle($title);
        $this->setPrintHeader(false);
        $this->SetMargins(10, 10, 10);
        $this->SetAutoPageBreak(true, 16);
        $this->setFooterMargin(11);
        $this->setLanguageArray(['w_page' => 'Página']);
        $this->setFooterFont(['dejavusans', '', 8]);
        $this->AddPage();
        $this->SetTextColor(29, 44, 62);
        $this->setCellPaddings(1.5, 1, 1.5, 1);
        $this->brand($company, $name, $title, $filters, $warehouse, $user);
        $this->sections($data);

        $this->SetFont('dejavusans', '', 8);
        $this->MultiCell(0, 5, $company?->report_footer ?: 'Documento generado desde Inventario POS.', 0, 'L');

        return $this->Output('reporte.pdf', 'S');
    }

    private function brand(?Company $company, string $name, string $title, array $filters, string $warehouse, string $user): void
    {
        $logo = $company?->logo_path;
        $path = $logo && Storage::disk('public')->exists($logo) ? Storage::disk('public')->path($logo) : null;
        $size = $path ? @getimagesize($path) : false;
        if ($size && $size[0] && $size[1]) {
            $scale = 20 / max($size[0], $size[1]);
            $this->Image($path, 10, 11, $size[0] * $scale, $size[1] * $scale);
        } else {
            $this->SetFillColor(33, 65, 96);
            $this->SetTextColor(255, 255, 255);
            $this->SetFont('dejavusans', 'B', 15);
            $this->Cell(19, 19, mb_strtoupper(mb_substr($name, 0, 2)), 0, 0, 'C', true);
        }

        $this->SetTextColor(29, 44, 62);
        $this->SetFont('dejavusans', 'B', 12);
        $this->MultiCell(87, 6, $name, 0, 'L', false, 1, 32, 10);
        $this->SetFont('dejavusans', '', 8);
        $details = array_filter([$company?->legal_name, $company?->tax_id ? 'NIT '.$company->tax_id : null, $company?->phone, $company?->address]);
        $this->MultiCell(87, 5, implode("\n", $details), 0, 'L', false, 1, 32, $this->GetY());
        $bottom = $this->GetY();

        $this->SetFont('dejavusans', 'B', 12);
        $this->MultiCell(81, 6, $title, 0, 'R', false, 1, 119, 10);
        $this->SetFont('dejavusans', '', 8);
        $period = $filters['from']->format('d/m/Y').' al '.$filters['to']->format('d/m/Y');
        $this->MultiCell(81, 5, $period."\nAlmacén: ".$warehouse."\nGenerado: ".now()->format('d/m/Y H:i')."\nUsuario: ".$user, 0, 'R', false, 1, 119, $this->GetY());
        $y = max(31, $bottom, $this->GetY()) + 2;
        $this->SetDrawColor(33, 65, 96);
        $this->Line(10, $y, 200, $y);
        $this->SetY($y + 3);
    }

    private function sections(array $data): void
    {
        $money = fn ($value) => money_format_decimal($value ?? 0);
        $sales = $data['salesSummary'] ?? null;
        $buys = $data['purchasesSummary'] ?? null;
        if ($sales || $buys) {
            $metrics = match (true) {
                $sales && $buys => ['Ventas (Bs)' => $money($sales['total']), 'Tickets' => $sales['count'], 'Compras (Bs)' => $money($buys['total']), 'Órdenes de compra' => $buys['count']],
                (bool) $sales => ['Ventas' => $sales['count'], 'Descuento (Bs)' => $money($sales['discount']), 'Total (Bs)' => $money($sales['total'])],
                default => ['Compras' => $buys['count'], 'Subtotal (Bs)' => $money($buys['subtotal']), 'Total (Bs)' => $money($buys['total'])],
            };
            $widths = array_fill(0, count($metrics), self::WIDTH / count($metrics));
            $this->drawRow(array_keys($metrics), $widths, 0, true);
            $this->drawRow(array_values($metrics), $widths, 0);
            $this->Ln(3);
        }

        foreach (['salesByProduct' => 'Ventas por producto', 'purchasesByProduct' => 'Compras por producto'] as $key => $title) {
            if (isset($data[$key])) {
                $this->section($title, ['Producto', 'Unidades', 'Total (Bs)'], [112, 32, 46], 1,
                    $data[$key]->lazy()->map(fn ($r) => [$r->name, number_format($r->units), $money($r->total)]));
            }
        }
        if (isset($data['stockRows'])) {
            $this->section('Stock actual', ['Almacén', 'Producto', 'Stock'], [55, 105, 30], 2,
                $data['stockRows']->lazy()->map(fn ($r) => [$r->warehouse_name, $r->product_name, number_format($r->stock)]));
        }
        if (isset($data['cashRows'])) {
            $this->section('Cajas', ['Caja / Apertura / Usuario', 'Estado', 'Ventas (Bs)', 'Egresos (Bs)'], [88, 28, 37, 37], 2,
                $data['cashRows']->lazy()->map(fn ($r) => [($r->pointOfSale?->name ?? '-')."\n".$r->opened_at?->format('d/m/Y H:i').' · '.$r->user?->name,
                    $r->status === 'open' ? 'Abierta' : 'Cerrada', $money($r->sales_total), $money($r->expenses_total)]));
        }
        if (isset($data['voidedSales'])) {
            $this->section('Ventas anuladas', ['Comprobante / Fecha / Usuario', 'Almacén', 'Total (Bs)'], [90, 60, 40], 2,
                $data['voidedSales']->lazy()->map(fn ($r) => [$r->receipt_number."\n".$r->sale_date?->format('d/m/Y').' · '.$r->user?->name, $r->warehouse?->name ?? '-', $money($r->total)]));
        }
        if (isset($data['voidedPurchases'])) {
            $this->section('Compras anuladas', ['Referencia / Fecha / Almacén', 'Laboratorio o distribuidor', 'Total (Bs)'], [80, 70, 40], 2,
                $data['voidedPurchases']->lazy()->map(fn ($r) => [$r->reference."\n".$r->purchase_date?->format('d/m/Y').' · '.$r->warehouse?->name, $r->originLabel(), $money($r->total)]));
        }
    }

    private function section(string $title, array $columns, array $widths, int $numericFrom, iterable $rows): void
    {
        $started = false;
        foreach ($rows as $cells) {
            $this->SetFont('dejavusans', '', 8);
            $height = $this->rowHeight($cells, $widths);
            $break = $this->GetY() + $height + ($started ? 0 : 17) > $this->getPageHeight() - 16;
            if ($break) {
                $this->AddPage();
            }
            if (! $started || $break) {
                $this->sectionHeading($title, $columns, $widths, $numericFrom);
                $started = true;
            }
            $this->drawRow($cells, $widths, $numericFrom);
        }
        if (! $started) {
            if ($this->GetY() + 25 > $this->getPageHeight() - 16) {
                $this->AddPage();
            }
            $this->sectionHeading($title, $columns, $widths, $numericFrom);
            $this->drawRow(['Sin registros.'], [self::WIDTH], 1);
        }
        $this->Ln(3);
    }

    private function sectionHeading(string $title, array $columns, array $widths, int $numericFrom): void
    {
        $this->SetFont('dejavusans', 'B', 10);
        $this->Cell(0, 8, $title, 0, 1);
        $this->drawRow($columns, $widths, $numericFrom, true);
    }

    private function rowHeight(array $cells, array $widths): float
    {
        $height = 7;
        foreach ($cells as $i => $value) {
            $height = max($height, $this->getStringHeight($widths[$i], (string) $value) + 0.5);
        }

        return $height;
    }

    private function drawRow(array $cells, array $widths, int $numericFrom, bool $heading = false): void
    {
        $this->SetFont('dejavusans', $heading ? 'B' : '', 8);
        $this->SetFillColor(232, 239, 246);
        $this->SetDrawColor(178, 193, 207);
        $height = $this->rowHeight($cells, $widths);
        $x = 10;
        $y = $this->GetY();
        foreach ($cells as $i => $value) {
            $this->MultiCell($widths[$i], $height, (string) $value, 1, $i >= $numericFrom ? 'R' : 'L', $heading, 0, $x, $y);
            $x += $widths[$i];
        }
        $this->SetY($y + $height);
    }
}
