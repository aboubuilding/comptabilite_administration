<?php

namespace App\Exports;

use App\Models\Organisation;
use App\Services\Reporting\Etat;
use App\Support\Argent;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class EtatExporter
{
    private function nom(Etat $etat, string $extension): string
    {
        return Str::slug($etat->titre).'-'.now()->format('Ymd-His').'.'.$extension;
    }

    public function xlsx(Etat $etat, Organisation $organisation)
    {
        $chemin = tempnam(sys_get_temp_dir(), 'etat');
        $gras = (new Style)->setFontBold();
        $montant = (new Style)->setFormat('#,##0.00');
        $totalMontant = (new Style)->setFontBold()->setFormat('#,##0.00');
        $writer = new Writer;
        $writer->openToFile($chemin);
        foreach ([$organisation->nom, $etat->titre, $etat->sousTitre, 'Édité le '.now()->format('d/m/Y H:i').' — montants en FCFA'] as $i => $texte) {
            $writer->addRow(new Row([Cell::fromValue($texte)], $i < 2 ? $gras : null));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(array_column($etat->colonnes, 0), $gras));
        $ecrire = function (array $valeurs, bool $total) use ($writer, $etat, $gras, $montant, $totalMontant) {
            $cellules = [];
            foreach ($etat->colonnes as $i => [$_, $type]) {
                $v = $valeurs[$i] ?? null;
                if (in_array($type, ['montant', 'taux', 'nombre'], true) && is_string($v) && is_numeric($v)) {
                    // Conversion numérique à la seule écriture de la cellule, après tous les calculs décimaux.
                    $cellules[] = Cell::fromValue((float) $v, $total ? $totalMontant : $montant);
                } else {
                    // Une cellule texte commençant par un signe de formule est neutralisée.
                    $texte = (string) $v;
                    $cellules[] = Cell::fromValue(preg_match('/^[=+\-@]/', $texte) ? "'".$texte : $texte, $total ? $gras : null);
                }
            }
            $writer->addRow(new Row($cellules));
        };
        foreach ($etat->lignes as $l) {
            $ecrire($l, false);
        }
        if ($etat->totaux) {
            $ecrire($etat->totaux, true);
        }
        $writer->close();

        return response()->download($chemin, $this->nom($etat, 'xlsx'))->deleteFileAfterSend();
    }

    public function pdf(Etat $etat, Organisation $organisation)
    {
        $logo = $organisation->logo && Storage::disk('local')->exists($organisation->logo)
            ? 'data:'.Storage::disk('local')->mimeType($organisation->logo).';base64,'.base64_encode(Storage::disk('local')->get($organisation->logo)) : null;
        $pdf = Pdf::loadView('etats.pdf', compact('etat', 'organisation', 'logo'))->setPaper('a4', 'landscape');
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $dompdf->getCanvas()->page_text(740, 565, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 8, [0.4, 0.4, 0.4]);

        return $pdf->download($this->nom($etat, 'pdf'));
    }

    public static function cellule(mixed $valeur, string $type): string
    {
        if ($valeur === null || $valeur === '') {
            return $type === 'taux' ? '—' : '';
        }

        return match ($type) {
            'montant', 'nombre' => is_numeric($valeur) ? Argent::format((string) $valeur, false) : (string) $valeur,
            'taux' => Argent::formatTaux((string) $valeur),
            default => (string) $valeur,
        };
    }
}
