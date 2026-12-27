<?php

defined('BASEPATH') or exit('No direct script access allowed');

use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\Tcpdf\Fpdi;

class Esignature_pdf_service
{
    public function inspect_pdf(string $pdfPath): array
    {
        if (!is_file($pdfPath) || filesize($pdfPath) < 8) {
            return ['ok' => false, 'error' => _l('esignature_err_invalid_pdf')];
        }

        $fh = @fopen($pdfPath, 'rb');
        if (!$fh) {
            return ['ok' => false, 'error' => _l('esignature_err_invalid_pdf')];
        }
        $head = fread($fh, 1024);
        fclose($fh);

        if (strpos($head, '%PDF-') === false) {
            return ['ok' => false, 'error' => _l('esignature_err_invalid_pdf')];
        }

        if ($this->is_pdf_encrypted($pdfPath)) {
            return ['ok' => false, 'error' => _l('esignature_err_encrypted_pdf')];
        }

        $sha256 = hash_file('sha256', $pdfPath);

        try {
            $fpdi = new Fpdi();
            $pageCount = $fpdi->setSourceFile($pdfPath);
            return [
                'ok'          => true,
                'render_mode' => 'fpdi_vector',
                'page_count'  => (int) $pageCount,
                'needs_raster'=> false,
                'sha256'      => $sha256,
            ];
        } catch (PdfParserException $e) {
            $msg = strtolower($e->getMessage());
            if (strpos($msg, 'encrypt') !== false || strpos($msg, 'password') !== false) {
                return ['ok' => false, 'error' => _l('esignature_err_encrypted_pdf')];
            }
            // Modern compressed PDF 1.5+ (Word / browser export): use raster page fallback
            return [
                'ok'           => true,
                'render_mode'  => 'raster_images',
                'page_count'   => 0,
                'needs_raster' => true,
                'sha256'       => $sha256,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'           => true,
                'render_mode'  => 'raster_images',
                'page_count'   => 0,
                'needs_raster' => true,
                'sha256'       => $sha256,
            ];
        }
    }

    private function is_pdf_encrypted(string $pdfPath): bool
    {
        $size = filesize($pdfPath);
        $fh = @fopen($pdfPath, 'rb');
        if (!$fh) {
            return false;
        }
        $tailOffset = max(0, $size - 65536);
        fseek($fh, $tailOffset);
        $tail = fread($fh, 65536);
        rewind($fh);
        $head = fread($fh, 65536);
        fclose($fh);

        $sample = $head . "\n" . $tail;
        return (bool) preg_match('/\/Encrypt(\s+\d+\s+\d+\s+R|\s*<<)/', $sample);
    }

    public function compile_html_to_pdf(string $html, string $outputPath, string $title = ''): array
    {
        $dir = dirname($outputPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Perfex CRM E-Signature');
        $pdf->SetAuthor((string) get_option('companyname'));
        $pdf->SetTitle($title ?: 'Contract Document');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('dejavusans', '', 10.5);
        $pdf->AddPage();

        // Normalize common WYSIWYG HTML for TCPDF
        $cleanHtml = '<style>body{font-family:dejavusans;font-size:10.5pt;line-height:1.45;color:#111827;} table{border-collapse:collapse;width:100%;} td,th{border:1px solid #d1d5db;padding:5px;}</style>' . $html;
        $pdf->writeHTML($cleanHtml, true, false, true, false, '');
        $pageCount = (int) $pdf->getNumPages();
        $pdf->Output($outputPath, 'F');

        return [
            'ok'          => true,
            'page_count'  => $pageCount,
            'render_mode' => 'fpdi_vector',
            'sha256'      => hash_file('sha256', $outputPath),
        ];
    }

    public function generate_signed_pdf($document, array $signers, array $fields, array $events): array
    {
        $docDir = esignature_doc_dir((int) $document->id);
        $originalPath = $docDir . $document->original_file;
        if (!is_file($originalPath)) {
            throw new \RuntimeException('Original PDF missing on disk.');
        }

        $fieldsByPage = [];
        foreach ($fields as $f) {
            $fieldsByPage[(int) $f['page_number']][] = $f;
        }

        if ($document->render_mode === 'fpdi_vector') {
            $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetCreator('Perfex CRM E-Signature');
            $pdf->SetTitle($document->title);

            $pageCount = $pdf->setSourceFile($originalPath);
            for ($p = 1; $p <= $pageCount; $p++) {
                $tplId = $pdf->importPage($p);
                $size = $pdf->getTemplateSize($tplId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height'], true);
                $this->stamp_fields_on_page($pdf, $fieldsByPage[$p] ?? [], (float) $size['width'], (float) $size['height'], $docDir);
            }
        } else {
            $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetCreator('Perfex CRM E-Signature');
            $pdf->SetTitle($document->title);

            $pagesDir = $docDir . 'pages/';
            $pageCount = max(1, (int) $document->page_count);
            for ($p = 1; $p <= $pageCount; $p++) {
                $imgPath = $pagesDir . 'page_' . $p . '.png';
                if (!is_file($imgPath)) {
                    throw new \RuntimeException('Missing rasterized page image: page_' . $p . '.png');
                }
                $info = @getimagesize($imgPath);
                $pxW = $info ? (float) $info[0] : 1240.0;
                $pxH = $info ? (float) $info[1] : 1754.0;
                $wMm = 210.0;
                $hMm = $wMm * ($pxH / max(1.0, $pxW));
                $orientation = $wMm > $hMm ? 'L' : 'P';

                $pdf->AddPage($orientation, [$wMm, $hMm]);
                $pdf->Image($imgPath, 0, 0, $wMm, $hMm, 'PNG');
                $this->stamp_fields_on_page($pdf, $fieldsByPage[$p] ?? [], $wMm, $hMm, $docDir);
            }
        }

        $this->append_certificate_page($pdf, $document, $signers, $events, $docDir);

        $signedFilename = 'signed_' . $document->id . '.pdf';
        $signedPath = $docDir . $signedFilename;
        $pdf->Output($signedPath, 'F');

        return [
            'signed_file'   => $signedFilename,
            'signed_sha256' => hash_file('sha256', $signedPath),
            'signed_path'   => $signedPath,
        ];
    }

    private function stamp_fields_on_page(\TCPDF $pdf, array $fields, float $pageW, float $pageH, string $docDir): void
    {
        foreach ($fields as $f) {
            $x = ($f['x_pct'] / 100.0) * $pageW;
            $y = ($f['y_pct'] / 100.0) * $pageH;
            $w = max(4.0, ($f['w_pct'] / 100.0) * $pageW);
            $h = max(3.0, ($f['h_pct'] / 100.0) * $pageH);
            $val = (string) ($f['value'] ?? '');

            if ($val === '' && $f['field_type'] !== 'checkbox') {
                continue;
            }

            if ($f['field_type'] === 'signature' || $f['field_type'] === 'initials') {
                $sigPath = esignature_safe_realpath($docDir . $val, $docDir);
                if ($sigPath && is_file($sigPath)) {
                    $info = @getimagesize($sigPath);
                    if ($info) {
                        $ratio = min($w / max(1, $info[0]), $h / max(1, $info[1]));
                        $drawW = $info[0] * $ratio;
                        $drawH = $info[1] * $ratio;
                        $drawX = $x + ($w - $drawW) / 2.0;
                        $drawY = $y + ($h - $drawH) / 2.0;
                        $pdf->Image($sigPath, $drawX, $drawY, $drawW, $drawH, 'PNG');
                    }
                }
            } elseif ($f['field_type'] === 'checkbox') {
                if ($val === '1' || $val === 'true' || $val === 'checked') {
                    $pdf->SetDrawColor(17, 24, 39);
                    $pdf->SetLineWidth(0.45);
                    $cx = $x + $w * 0.2;
                    $cy = $y + $h * 0.52;
                    $mx = $x + $w * 0.42;
                    $my = $y + $h * 0.78;
                    $ex = $x + $w * 0.82;
                    $ey = $y + $h * 0.22;
                    $pdf->Line($cx, $cy, $mx, $my);
                    $pdf->Line($mx, $my, $ex, $ey);
                }
            } else {
                $fontSize = max(7.0, min(11.0, $h * 1.4));
                $pdf->SetFont('dejavusans', '', $fontSize);
                $pdf->SetTextColor(17, 24, 39);
                $pdf->SetXY($x, $y);
                $pdf->MultiCell($w, $h, $val, 0, 'L', false, 1, $x, $y, true, 0, false, true, $h, 'M');
            }
        }
    }

    private function append_certificate_page(\TCPDF $pdf, $document, array $signers, array $events, string $docDir): void
    {
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage('P', 'A4');

        $envelopePayload = json_encode([
            'document_id'     => (int) $document->id,
            'original_sha256' => $document->original_sha256,
            'signers'         => array_map(static fn($s) => [
                'email'     => $s['email'],
                'signed_at' => $s['signed_at'],
                'ip'        => $s['ip_address'],
            ], $signers),
        ]);
        $envelopeHash = hash('sha256', (string) $envelopePayload);

        $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $html = '
        <style>
            h1 { font-size: 16pt; color: #0f172a; margin-bottom: 4px; }
            .sub { font-size: 9pt; color: #475569; margin-bottom: 12px; }
            .box { background-color: #f8fafc; border: 1px solid #cbd5e1; padding: 8px; margin-bottom: 10px; }
            table { border-collapse: collapse; width: 100%; font-size: 8.5pt; margin-bottom: 12px; }
            th { background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: left; padding: 5px; border: 1px solid #cbd5e1; }
            td { padding: 5px; border: 1px solid #cbd5e1; vertical-align: top; }
            code { font-family: courier; font-size: 8pt; }
        </style>
        <h1>Certificate of Completion</h1>
        <div class="sub">Generated by ' . $esc(get_option('companyname')) . ' &middot; Simple Electronic Signature Audit Trail</div>
        <div class="box">
            <strong>Document:</strong> ' . $esc($document->title) . ' (ID #' . (int) $document->id . ')<br/>
            <strong>Status:</strong> Completed &middot; <strong>Completed At:</strong> ' . $esc(date('Y-m-d H:i:s T')) . '<br/>
            <strong>Original File SHA-256:</strong> <code>' . $esc($document->original_sha256) . '</code><br/>
            <strong>Audit Envelope SHA-256:</strong> <code>' . $esc($envelopeHash) . '</code>
        </div>
        <h3>Signers</h3>
        <table>
            <thead>
                <tr>
                    <th width="8%">#</th>
                    <th width="24%">Name &amp; Email</th>
                    <th width="18%">Signed At</th>
                    <th width="14%">IP Address</th>
                    <th width="20%">Browser / Device</th>
                    <th width="16%">Signature</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($signers as $s) {
            $sigImgHtml = '';
            if (!empty($s['signature_image_path'])) {
                $sigPath = esignature_safe_realpath($docDir . $s['signature_image_path'], $docDir);
                if ($sigPath && is_file($sigPath)) {
                    $b64 = base64_encode((string) file_get_contents($sigPath));
                    $sigImgHtml = '<img src="@' . $b64 . '" height="24" />';
                }
            }
            $browser = esignature_parse_browser($s['user_agent'] ?? '');
            $html .= '<tr>
                <td>' . (int) $s['signer_order'] . '</td>
                <td><strong>' . $esc($s['name']) . '</strong><br/>' . $esc($s['email']) . '</td>
                <td>' . $esc($s['signed_at'] ?: '-') . '<br/><span style="color:#475569;">Consent: ' . $esc($s['consent_agreed_at'] ?: 'Yes') . '</span></td>
                <td>' . $esc($s['ip_address'] ?: '-') . '</td>
                <td>' . $esc($browser) . '<br/><span style="font-size:7pt;color:#64748b;">' . $esc(mb_substr((string) ($s['user_agent'] ?? ''), 0, 90)) . '</span></td>
                <td>' . $sigImgHtml . '</td>
            </tr>';
        }

        $html .= '</tbody></table>
        <h3>Audit Event Log</h3>
        <table>
            <thead>
                <tr>
                    <th width="19%">Timestamp</th>
                    <th width="16%">Event</th>
                    <th width="27%">Actor</th>
                    <th width="14%">IP Address</th>
                    <th width="24%">Details</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($events as $ev) {
            $actor = trim(($ev['actor_name'] ?? '') . (!empty($ev['actor_email']) ? ' (' . $ev['actor_email'] . ')' : ''));
            $meta = '';
            if (!empty($ev['metadata_json'])) {
                $decoded = json_decode($ev['metadata_json'], true);
                if (is_array($decoded)) {
                    $parts = [];
                    foreach ($decoded as $k => $v) {
                        $parts[] = $k . ': ' . (is_scalar($v) ? (string) $v : json_encode($v));
                    }
                    $meta = implode(', ', $parts);
                }
            }
            $html .= '<tr>
                <td>' . $esc($ev['created_at']) . '</td>
                <td>' . $esc(strtoupper(str_replace('_', ' ', $ev['event_type']))) . '</td>
                <td>' . $esc($actor ?: $ev['actor_type']) . '</td>
                <td>' . $esc($ev['ip_address'] ?: '-') . '</td>
                <td>' . $esc(mb_substr($meta, 0, 120)) . '</td>
            </tr>';
        }

        $html .= '</tbody></table>';

        $pdf->SetFont('dejavusans', '', 9);
        $pdf->writeHTML($html, true, false, true, false, '');
    }
}
