<?php

/*
| Catalogue des permissions « module.action » et les trois profils de l'application.
| Le code ne teste jamais un nom de rôle : seuls les droits comptent.
*/

$permissions = [
    'Administration' => [
        'organisation.gerer' => 'Gérer la fiche et les paramètres de l\'organisation',
        'directions.gerer' => 'Gérer les directions et services',
        'exercices.gerer' => 'Gérer les exercices budgétaires',
        'devises.gerer' => 'Gérer les devises et leurs parités',
        'utilisateurs.gerer' => 'Gérer les utilisateurs',
    ],
    'Projets PIP' => [
        'projets.consulter' => 'Consulter les projets PIP',
        'projets.gerer' => 'Créer, modifier, clôturer et rouvrir les projets PIP',
    ],
    'PTBA' => [
        'ptba.consulter' => 'Consulter les PTBA',
        'ptba.saisir' => 'Élaborer et modifier les PTBA',
        'ptba.cloturer' => 'Clôturer, rouvrir et archiver un PTBA',
        'suivi.saisir' => 'Saisir le suivi physique',
        'tdr.consulter' => 'Consulter les TDR',
        'tdr.gerer' => 'Rédiger, modifier et annuler les TDR',
    ],
    'Financements' => [
        'financements.consulter' => 'Consulter les financements',
        'financements.gerer' => 'Gérer bailleurs et sources',
        'mobilisations.saisir' => 'Saisir les mobilisations de fonds',
        'mobilisations.annuler' => 'Annuler une mobilisation',
    ],
    'Marchés et tiers' => [
        'fournisseurs.consulter' => 'Consulter les fournisseurs',
        'fournisseurs.gerer' => 'Gérer les fournisseurs',
        'fournisseurs.coordonnees_bancaires' => 'Voir et modifier les coordonnées bancaires (journalisé)',
        'marches.consulter' => 'Consulter les marchés',
        'marches.gerer' => 'Gérer marchés, avenants, livrables et factures',
    ],
    'Exécution' => [
        'circuits.consulter' => 'Consulter les circuits de la dépense',
        'circuits.gerer' => 'Paramétrer et publier les circuits de la dépense',
        'engagements.consulter' => 'Consulter les dépenses',
        'engagements.saisir' => 'Lancer une dépense, saisir les phases d\'engagement et de contrôle',
        'engagements.annuler' => 'Rectifier ou annuler une saisie d\'engagement ou de contrôle',
        'mandatements.consulter' => 'Consulter les ordonnancements',
        'mandatements.saisir' => 'Saisir les ordonnancements',
        'mandatements.annuler' => 'Rectifier ou annuler un ordonnancement',
        'decaissements.consulter' => 'Consulter les décaissements',
        'decaissements.saisir' => 'Saisir les décaissements',
        'decaissements.annuler' => 'Rectifier ou annuler un décaissement',
        'depenses.valider' => 'Valider ou rejeter les saisies des phases soumises à validation',
    ],
    'Hors PTBA' => [
        'hors_ptba.consulter' => 'Consulter les lignes hors PTBA et la nomenclature PIP',
        'hors_ptba.gerer' => 'Gérer catégories, nomenclature PIP et lignes hors PTBA',
    ],
    'Reporting et audit' => [
        'reporting.consulter' => 'Consulter tableaux de bord et états',
        'reporting.exporter' => 'Exporter les états',
        'imports.gerer' => 'Importer des données Excel',
        'audit.consulter' => 'Consulter le journal d\'audit et les parcours',
    ],
];

$consultation = ['circuits.consulter', 'projets.consulter', 'ptba.consulter', 'tdr.consulter', 'financements.consulter', 'fournisseurs.consulter', 'marches.consulter',
    'engagements.consulter', 'mandatements.consulter', 'decaissements.consulter', 'hors_ptba.consulter',
    'reporting.consulter', 'reporting.exporter'];

return [
    'permissions' => $permissions,

    'profils' => [
        // Tout, dans son organisation.
        'administrateur' => ['Administrateur', array_keys(array_merge(...array_values($permissions)))],
        // Consultation seule.
        'directeur' => ['Directeur', array_merge($consultation, ['audit.consulter'])],
        // Consultation et saisie des opérations de son organisation, sans utilisateurs ni paramètres.
        'comptable' => ['Comptable', array_merge($consultation, [
            'projets.gerer', 'ptba.saisir', 'ptba.cloturer', 'suivi.saisir', 'tdr.gerer', 'financements.gerer', 'mobilisations.saisir', 'mobilisations.annuler',
            'fournisseurs.gerer', 'fournisseurs.coordonnees_bancaires', 'marches.gerer', 'engagements.saisir', 'engagements.annuler',
            'mandatements.saisir', 'mandatements.annuler', 'decaissements.saisir', 'decaissements.annuler', 'depenses.valider', 'hors_ptba.gerer', 'imports.gerer',
        ])],
    ],
];
