<?php

namespace App\Support;

use App\Models as M;
use Illuminate\Database\Eloquent\Model;

/**
 * Référentiels simples : une définition par écran (colonnes, champs, règles, droits).
 * Aucune suppression : un référentiel est désactivé.
 */
final class Referentiels
{
    private const CODE = ['required', 'string', 'max:30'];

    private const LIBELLE = ['required', 'string', 'max:255'];

    public static function definition(string $cle): array
    {
        $actif = ['libelle' => 'Actif', 'type' => 'checkbox', 'regles' => ['nullable', 'boolean']];
        $code = fn (string $table, ?Model $m) => ['libelle' => 'Code', 'regles' => [...self::CODE, Regles::unique($table, 'code', $m?->id)], 'liste' => true];
        $libelle = ['libelle' => 'Libellé', 'regles' => self::LIBELLE, 'liste' => true];

        $definitions = [
            'directions' => fn ($m) => ['modele' => M\Direction::class, 'titre' => 'Directions', 'consulter' => 'directions.gerer', 'gerer' => 'directions.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('directions', $m), 'libelle' => $libelle, 'actif' => $actif]],
            'services' => fn ($m) => ['modele' => M\Service::class, 'titre' => 'Services', 'consulter' => 'directions.gerer', 'gerer' => 'directions.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('services', $m), 'libelle' => $libelle,
                    'direction_id' => ['libelle' => 'Direction de rattachement', 'options' => M\Direction::orderBy('code')->pluck('libelle', 'id'), 'regles' => ['nullable', Regles::existe('directions')], 'liste' => true],
                    'actif' => $actif]],
            'exercices' => fn ($m) => ['modele' => M\Exercice::class, 'titre' => 'Exercices budgétaires', 'consulter' => 'exercices.gerer', 'gerer' => 'exercices.gerer', 'recherche' => ['annee'], 'tri' => 'annee',
                'champs' => [
                    'annee' => ['libelle' => 'Année', 'type' => 'number', 'regles' => ['required', 'integer', 'between:2000,2100', Regles::unique('exercices_budgetaires', 'annee', $m?->id)], 'liste' => true],
                    'date_debut' => ['libelle' => 'Début', 'type' => 'date', 'regles' => ['required', 'date'], 'liste' => true],
                    'date_fin' => ['libelle' => 'Fin', 'type' => 'date', 'regles' => ['required', 'date', 'after:date_debut'], 'liste' => true],
                    'statut' => ['libelle' => 'Statut', 'options' => M\Exercice::STATUTS, 'regles' => ['required', 'in:'.implode(',', array_keys(M\Exercice::STATUTS))], 'liste' => true],
                ],
                'controle' => function (array $d, ?M\Exercice $m) {
                    $permis = ['preparation' => ['preparation', 'ouvert'], 'ouvert' => ['ouvert', 'cloture'], 'cloture' => ['cloture', 'ouvert', 'archive'], 'archive' => ['archive']];
                    RegleMetier::si(! $m && ! in_array($d['statut'], ['preparation', 'ouvert'], true), 'Un nouvel exercice est « en préparation » ou « ouvert ».');
                    RegleMetier::si($m && ! in_array($d['statut'], $permis[$m->statut], true), 'Transition de statut interdite.');
                    RegleMetier::si($m && $m->statut !== 'preparation' && ($d['date_debut'] !== $m->date_debut->toDateString() || $d['date_fin'] !== $m->date_fin->toDateString()), 'Les dates d\'un exercice ouvert ou clôturé ne changent plus.');
                }],
            'bailleurs' => fn ($m) => ['modele' => M\Bailleur::class, 'titre' => 'Bailleurs et partenaires', 'consulter' => 'financements.consulter', 'gerer' => 'financements.gerer', 'recherche' => ['sigle', 'nom'], 'tri' => 'sigle',
                'champs' => [
                    'sigle' => ['libelle' => 'Sigle', 'regles' => [...self::CODE, Regles::unique('bailleurs', 'sigle', $m?->id)], 'liste' => true],
                    'nom' => ['libelle' => 'Nom', 'regles' => self::LIBELLE, 'liste' => true],
                    'type_partenaire' => ['libelle' => 'Type de partenaire', 'options' => M\Bailleur::TYPES, 'regles' => ['required', 'in:'.implode(',', array_keys(M\Bailleur::TYPES))], 'liste' => true],
                    'adresse' => ['libelle' => 'Adresse', 'regles' => ['nullable', 'string', 'max:255']],
                    'telephone' => ['libelle' => 'Téléphone', 'regles' => ['nullable', 'string', 'max:50']],
                    'email' => ['libelle' => 'Courriel', 'type' => 'email', 'regles' => ['nullable', 'email'], 'liste' => true],
                    'contact' => ['libelle' => 'Contacts', 'regles' => ['nullable', 'string', 'max:255']],
                    'informations' => ['libelle' => 'Informations complémentaires', 'type' => 'textarea', 'regles' => ['nullable', 'string', 'max:2000']],
                    'actif' => $actif]],
            'sources' => fn ($m) => ['modele' => M\SourceFinancement::class, 'titre' => 'Sources de financement', 'consulter' => 'financements.consulter', 'gerer' => 'financements.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('sources_financement', $m), 'libelle' => $libelle,
                    'type' => ['libelle' => 'Type', 'options' => M\SourceFinancement::TYPES, 'regles' => ['required', 'in:'.implode(',', array_keys(M\SourceFinancement::TYPES))], 'liste' => true],
                    'bailleur_id' => ['libelle' => 'Bailleur', 'options' => M\Bailleur::orderBy('sigle')->pluck('sigle', 'id'), 'regles' => ['nullable', Regles::existe('bailleurs')], 'liste' => true],
                    'actif' => $actif]],
            'fournisseurs' => fn ($m) => ['modele' => M\Fournisseur::class, 'titre' => 'Fournisseurs', 'consulter' => 'fournisseurs.consulter', 'gerer' => 'fournisseurs.gerer', 'recherche' => ['code', 'raison_sociale', 'identifiant_fiscal'], 'tri' => 'raison_sociale', 'fiche' => 'fournisseurs.show',
                'champs' => ['code' => $code('fournisseurs', $m),
                    'raison_sociale' => ['libelle' => 'Raison sociale', 'regles' => self::LIBELLE, 'liste' => true],
                    'nom_commercial' => ['libelle' => 'Nom commercial', 'regles' => ['nullable', 'string', 'max:255']],
                    'identifiant_fiscal' => ['libelle' => 'Identifiant fiscal', 'regles' => ['nullable', 'string', 'max:60', Regles::unique('fournisseurs', 'identifiant_fiscal', $m?->id)], 'liste' => true],
                    'type' => ['libelle' => 'Type', 'options' => M\Fournisseur::TYPES, 'regles' => ['required', 'in:'.implode(',', array_keys(M\Fournisseur::TYPES))], 'liste' => true],
                    'adresse' => ['libelle' => 'Adresse', 'regles' => ['nullable', 'string', 'max:255']],
                    'telephone' => ['libelle' => 'Téléphone', 'regles' => ['nullable', 'string', 'max:50'], 'liste' => true],
                    'email' => ['libelle' => 'Courriel', 'type' => 'email', 'regles' => ['nullable', 'email']],
                    'contact' => ['libelle' => 'Personne à contacter', 'regles' => ['nullable', 'string', 'max:255']],
                    'actif' => $actif]],
            'beneficiaires' => fn ($m) => ['modele' => M\Beneficiaire::class, 'titre' => 'Bénéficiaires', 'consulter' => 'fournisseurs.consulter', 'gerer' => 'fournisseurs.gerer', 'recherche' => ['code', 'nom', 'identifiant'], 'tri' => 'nom', 'fiche' => 'beneficiaires.show',
                'champs' => ['code' => $code('beneficiaires', $m),
                    'nom' => ['libelle' => 'Nom ou dénomination', 'regles' => ['required', 'string', 'max:255', Regles::unique('beneficiaires', 'nom', $m?->id)], 'liste' => true],
                    'type' => ['libelle' => 'Type', 'options' => M\Beneficiaire::TYPES, 'regles' => ['required', 'in:'.implode(',', array_keys(M\Beneficiaire::TYPES))], 'liste' => true],
                    'identifiant' => ['libelle' => 'Identifiant (matricule, pièce, IFU…)', 'regles' => ['nullable', 'string', 'max:60'], 'liste' => true],
                    'telephone' => ['libelle' => 'Téléphone', 'regles' => ['nullable', 'string', 'max:50']],
                    'adresse' => ['libelle' => 'Adresse', 'regles' => ['nullable', 'string', 'max:255']],
                    'actif' => $actif]],
            'comptes-tresorerie' => fn ($m) => ['modele' => M\CompteTresorerie::class, 'titre' => 'Comptes bancaires et caisses', 'consulter' => 'decaissements.consulter', 'gerer' => 'decaissements.saisir', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('comptes_tresorerie', $m), 'libelle' => $libelle,
                    'type' => ['libelle' => 'Type', 'options' => M\CompteTresorerie::TYPES, 'regles' => ['required', 'in:banque,caisse'], 'liste' => true],
                    'numero_compte' => ['libelle' => 'Numéro de compte', 'regles' => ['nullable', 'string', 'max:60']],
                    'actif' => $actif]],
            'devises' => fn ($m) => ['modele' => M\Devise::class, 'titre' => 'Devises', 'consulter' => 'engagements.consulter', 'gerer' => 'devises.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => [
                    'code' => ['libelle' => 'Code ISO', 'regles' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Regles::unique('devises', 'code', $m?->id)], 'liste' => true],
                    'libelle' => $libelle,
                    'parite' => ['libelle' => 'Parité en FCFA (taux proposé, facultatif)', 'regles' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,6'], 'liste' => true],
                    'actif' => $actif],
                'controle' => function (array $d, ?M\Devise $m) {
                    RegleMetier::si(! $m && $d['code'] === M\Devise::REFERENCE, 'La devise de référence XOF existe déjà.');
                    RegleMetier::si($m?->reference && ($d['code'] !== M\Devise::REFERENCE || ! $d['actif'] || $d['parite'] === null || bccomp((string) $d['parite'], '1', 6) !== 0),
                        'La devise de référence XOF garde son code, sa parité de 1 et reste active.');
                }],
            'categories' => fn ($m) => ['modele' => M\CategorieDepense::class, 'titre' => 'Catégories de dépenses', 'consulter' => 'hors_ptba.consulter', 'gerer' => 'hors_ptba.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('categories_depenses', $m), 'libelle' => $libelle, 'actif' => $actif]],
            'rubriques-pip' => fn ($m) => ['modele' => M\RubriquePip::class, 'titre' => 'Nomenclature PIP', 'consulter' => 'hors_ptba.consulter', 'gerer' => 'hors_ptba.gerer', 'recherche' => ['code', 'libelle'], 'tri' => 'code',
                'champs' => ['code' => $code('rubriques_pip', $m), 'libelle' => $libelle, 'actif' => $actif]],
        ];

        abort_unless(isset($definitions[$cle]), 404);

        return ['fabrique' => $definitions[$cle]];
    }

    public static function charger(string $cle, ?Model $modele = null): array
    {
        return self::definition($cle)['fabrique']($modele);
    }
}
