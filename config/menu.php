<?php

/*
| Menu horizontal : [libellé, route, paramètres, permission (null = tout utilisateur de l'organisation), icône].
| Une entrée n'est affichée que si la permission est accordée ; un groupe vide disparaît.
*/
return [
    '' => [
        ['Tableau de bord', 'tableau-de-bord', [], null, 'speedometer2'],
    ],
    'PTBA' => [
        ['Projets PIP', 'projets.index', [], 'projets.consulter', 'kanban'],
        ['Plans de travail (PTBA)', 'ptbas.index', [], 'ptba.consulter', 'journal-richtext'],
        ['Créer un PTBA', 'ptbas.create', [], 'ptba.saisir', 'plus-circle'],
        ['TDR', 'tdrs.index', [], 'tdr.consulter', 'file-earmark-richtext'],
        ['Activités', 'activites', [], 'ptba.consulter', 'list-task'],
        ['Suivi physique', 'suivi', [], 'ptba.consulter', 'bar-chart-steps'],
    ],
    'Financements' => [
        ['Financements par source', 'financements', [], 'financements.consulter', 'pie-chart'],
        ['Bailleurs et partenaires', 'referentiels.index', ['bailleurs'], 'financements.consulter', 'bank'],
        ['Sources de financement', 'referentiels.index', ['sources'], 'financements.consulter', 'cash-stack'],
        ['Mobilisations', 'mobilisations.index', [], 'financements.consulter', 'box-arrow-in-down'],
    ],
    'Marchés et tiers' => [
        ['Marchés et commandes', 'marches.index', [], 'marches.consulter', 'file-earmark-text'],
        ['Livrables', 'livrables.index', [], 'marches.consulter', 'box-seam'],
        ['Factures', 'factures.index', [], 'marches.consulter', 'receipt'],
        ['Fournisseurs', 'referentiels.index', ['fournisseurs'], 'fournisseurs.consulter', 'truck'],
        ['Bénéficiaires', 'referentiels.index', ['beneficiaires'], 'fournisseurs.consulter', 'people'],
    ],
    'Exécution' => [
        ['Dépenses', 'depenses.index', [], 'engagements.consulter', 'pen'],
        ['Nouvelle dépense', 'depenses.create', [], 'engagements.saisir', 'plus-circle'],
        ['Saisies à valider', 'validations.index', [], 'depenses.valider', 'hourglass-split'],
        ['Comptes et caisses', 'referentiels.index', ['comptes-tresorerie'], 'decaissements.consulter', 'wallet2'],
        ['Circuits de la dépense', 'circuits.index', [], 'circuits.consulter', 'signpost-2'],
    ],
    'Dépenses hors PTBA' => [
        ['Dépenses hors PTBA', 'depenses.index', ['rattachement' => 'hors_ptba'], 'engagements.consulter', 'bag'],
        ['Lignes et crédits hors PTBA', 'lignes-hors.index', [], 'hors_ptba.consulter', 'table'],
        ['Catégories de dépenses', 'referentiels.index', ['categories'], 'hors_ptba.consulter', 'tags'],
        ['Nomenclature PIP', 'referentiels.index', ['rubriques-pip'], 'hors_ptba.consulter', 'diagram-3'],
    ],
    'Reporting' => [
        ['Situation financière', 'situation', [], 'reporting.consulter', 'graph-up'],
        ['États et exports', 'etats.index', [], 'reporting.consulter', 'printer'],
        ['Import Excel d\'un PTBA', 'imports.index', [], 'imports.gerer', 'file-earmark-arrow-up'],
    ],
    'Audit' => [
        ['Journal d\'audit', 'audit.index', [], 'audit.consulter', 'shield-check'],
        ['Parcours d\'une dépense', 'audit.parcours', [], 'audit.consulter', 'signpost-split'],
    ],
    'Administration' => [
        ['Organisation', 'admin.organisation', [], 'organisation.gerer', 'building'],
        ['Directions', 'referentiels.index', ['directions'], 'directions.gerer', 'diagram-2'],
        ['Services', 'referentiels.index', ['services'], 'directions.gerer', 'people'],
        ['Exercices budgétaires', 'referentiels.index', ['exercices'], 'exercices.gerer', 'calendar3'],
        ['Devises', 'referentiels.index', ['devises'], 'devises.gerer', 'currency-exchange'],
        ['Utilisateurs', 'admin.utilisateurs.index', [], 'utilisateurs.gerer', 'person-gear'],
    ],
    'Aide' => [
        ["Guide de l'administrateur (PDF)", 'guide', ['administrateur'], 'organisation.gerer', 'file-earmark-pdf'],
        ['Guide du comptable (PDF)', 'guide', ['comptable'], 'engagements.saisir', 'file-earmark-pdf'],
        ['Guide du directeur (PDF)', 'guide', ['directeur'], 'audit.consulter', 'file-earmark-pdf'],
    ],
];
