<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Règles d'interface vérifiées sur le HTML réellement produit. */
class ReglesInterface
{
    /** @return list<string> manquements constatés sur une page */
    public static function controler(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $x = new DOMXPath($dom);
        $classe = fn (string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
        $manquements = [];

        // 1. Tout bouton porte une icône.
        foreach ($x->query('//button[not('.$classe('btn-close').')] | //a['.$classe('btn').']') as $bouton) {
            if ($x->query('.//i['.$classe('bi').']', $bouton)->length === 0) {
                $manquements[] = 'bouton sans icône : « '.trim(preg_replace('/\s+/', ' ', $bouton->textContent)).' »';
            }
        }

        // 2. Un formulaire de moins de 5 champs est une fenêtre modale.
        foreach ($x->query('//form[translate(@method, "POST", "post") = "post"]') as $formulaire) {
            if ($x->query('ancestor-or-self::*['.$classe('modal').' or '.$classe('modal-content').']', $formulaire)->length) {
                continue;
            }
            $champs = [];
            foreach ($x->query('.//input[not(@type="hidden") and not(@type="submit")] | .//select | .//textarea', $formulaire) as $champ) {
                /** @var DOMElement $champ */
                // Chaque case d'une liste (permissions[]) compte comme un champ.
                $nom = $champ->getAttribute('name');
                $champs[str_ends_with($nom, '[]') ? $nom.$champ->getAttribute('value') : $nom] = true;
            }
            if ($champs && count($champs) < 5) {
                $manquements[] = 'formulaire court hors modale ('.count($champs).' champ(s) : '.implode(', ', array_keys($champs)).') vers '.$formulaire->getAttribute('action');
            }
        }

        // 3. Aucun identifiant en double (chaque modale a ses propres champs).
        $ids = [];
        foreach ($x->query('//*[@id]') as $element) {
            $ids[] = $element->getAttribute('id');
        }
        foreach (array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1)) as $id) {
            $manquements[] = "identifiant en double : $id";
        }

        // 4. Chaque bouton de fenêtre vise une fenêtre présente.
        foreach ($x->query('//*[@data-bs-toggle="modal"]') as $declencheur) {
            if (! in_array(ltrim($declencheur->getAttribute('data-bs-target'), '#'), $ids, true)) {
                $manquements[] = 'fenêtre absente : '.$declencheur->getAttribute('data-bs-target');
            }
        }

        return $manquements;
    }
}
