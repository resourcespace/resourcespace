<?php

/** Branded document pages shared by live signing and administrator preview. */
class ConsentManagerPDF extends TCPDF
{
    public string $consent_reference = '';
    public string $consent_organisation = '';
    public ?string $consent_logo = null;
    public int $consent_signature_page = 0;
    public float $consent_signature_y = 55;

    /**
     * Let TCPDF keep a document block together using its normal automatic pagination.
     * @param float $height Required block height in millimetres.
     * @return void
     */
    public function ensureSpace(float $height): void
    {
        $this->checkPageBreak($height);
    }

    /** Render the configured application logo and consent reference on every page. */
    public function Header(): void
    {
        if ($this->consent_logo !== null) {
            $previous = $GLOBALS['use_error_exception'] ?? false;
            $GLOBALS['use_error_exception'] = true;
            try {
                if (strtolower(pathinfo($this->consent_logo, PATHINFO_EXTENSION)) === 'svg') {
                    $this->ImageSVG($this->consent_logo, 18, 10, 48, 13);
                } else {
                    $dimensions = try_getimagesize($this->consent_logo);
                    if ($dimensions) {
                        $scale = min(48 / $dimensions[0], 13 / $dimensions[1]);
                        $this->Image($this->consent_logo, 18, 10,
                            $dimensions[0] * $scale, $dimensions[1] * $scale);
                    }
                }
            } catch (Throwable $e) {
                debug('Consent Manager: PDF logo could not be rendered');
            } finally {
                $GLOBALS['use_error_exception'] = $previous;
            }
        }
        $this->SetTextColor(65, 81, 99);
        $this->SetFont('dejavusans', '', 8);
        $this->SetXY(80, 10);
        $this->MultiCell(112, 5, $this->consent_organisation, 0, 'R');
        $this->SetXY(80, 20);
        $this->Cell(112, 5, $this->consent_reference, 0, 0, 'R');
        $this->SetDrawColor(217, 225, 233);
        $this->Line(18, 29, 192, 29);
    }

    /** Render page numbers and the durable consent reference. */
    public function Footer(): void
    {
        $this->SetY(-16);
        $this->SetDrawColor(217, 225, 233);
        $this->Line(18, $this->GetY() - 2, 192, $this->GetY() - 2);
        $this->SetFont('dejavusans', '', 8);
        $this->SetTextColor(90, 105, 120);
        $this->Cell(100, 6, $this->consent_reference);
        $this->Cell(74, 6, $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
    }
}
