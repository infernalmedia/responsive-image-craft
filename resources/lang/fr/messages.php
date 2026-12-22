<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Messages console — responsive-image-craft
    |--------------------------------------------------------------------------
    |
    | Chaînes destinées à l'utilisateur pour les commandes Artisan du package.
    | Les noms de disques, chemins de fichiers et clés de configuration restent
    | en anglais dans les messages.
    |
    */

    'common' => [
        'aborted' => 'Abandonné — rien n’a été supprimé.',
        'invalid_path' => 'Le chemin [:path] doit rester à l’intérieur du disque.',
        'yes' => 'oui',
        'no' => 'non',
    ],

    'prompts' => [
        'source_disk' => 'Quel disque contient les images sources ?',
        'source_disk_single' => 'Quel disque contient l’image source ?',
        'target_disk' => 'Quel disque contient les variantes générées ?',
        'source_directory' => 'Quel répertoire du disque source faut-il analyser ?',
        'target_directory' => 'Quel répertoire du disque cible faut-il analyser ?',
        'on_disk' => 'sur :disk',
    ],

    'menu' => [
        'unknown_task' => 'Tâche inconnue [:task].',
        'non_interactive' => 'Cette commande est interactive — appelez plutôt une tâche directement :',
        'select_label' => 'Que voulez-vous faire ?',
        'tasks' => [
            'generate' => 'Générer les variantes d’images responsives',
            'sync' => 'Synchroniser les médias avec un disque distant',
            'clean' => 'Nettoyer les variantes désuètes',
            'delete-source' => 'Supprimer une image source et ses variantes',
            'check' => 'Vérifier la configuration',
            'quit' => 'Quitter',
        ],
        'push_confirm' => 'Pousser les fichiers vers le disque distant ?',
        'check' => [
            'title' => 'Vérification de la configuration…',
            'disk_configured' => ':key [:disk] est un disque de fichiers configuré',
            'disk_not_configured' => ':key [:disk] n’est pas un disque de fichiers configuré',
            'disk_has_url' => ':key [:disk] a une url — les URL rendues seront préfixées',
            'disk_no_url' => ':key [:disk] n’a pas d’url — le rendu lancera InvalidDiskException',
            'manifest_writable' => 'le manifeste de dimensions [:manifest] est accessible en écriture',
            'manifest_not_writable' => 'le manifeste de dimensions [:manifest] n’est pas accessible en écriture',
            'rclone_found' => 'binaire rclone trouvé à [:binary] — le moteur de sync rapide sera utilisé',
            'rclone_not_found' => 'binaire rclone introuvable — la sync utilisera le moteur flysystem',
            'dirs_overlap' => 'les répertoires source et cible se chevauchent sur le même disque — les variantes sont ignorées comme sources, mais séparez les répertoires par clarté',
            'enabled' => '  images responsives activées : :state',
        ],
    ],

    'generate' => [
        'none_found' => 'Aucune image supportée trouvée.',
        'generated_count' => '{1} 1 image responsive générée avec succès à partir de|[2,*] :count images responsives générées avec succès à partir de',
        'treated_count' => '{1} 1 image source !|[2,*] :count images sources !',
        'skipped' => '{1} 1 image ignorée (déjà générée — utilisez --force pour régénérer).|[2,*] :count images ignorées (déjà générées — utilisez --force pour régénérer).',
        'errors' => '{1} 1 image a des erreurs ! Voir images-log.json sur le disque cible.|[2,*] :count images ont des erreurs ! Voir images-log.json sur le disque cible.',
        'would_process' => '{1} 1 image serait traitée.|[2,*] :count images seraient traitées.',
        'dispatched' => '{1} 1 job de génération d’image envoyé à la file d’attente [:queue].|[2,*] :count jobs de génération d’images envoyés à la file d’attente [:queue].',
        'select_mode' => 'Comment les images doivent-elles être traitées ?',
        'mode_process' => 'Les traiter maintenant',
        'mode_dry_run' => 'Simulation — lister les fichiers qui seraient générés',
        'mode_queue' => 'Envoyer un job par image à une file d’attente',
        'queue_label' => 'Sur quelle file d’attente les jobs doivent-ils rouler ?',
        'queue_sync_notice' => 'La connexion de file d’attente est « sync » : les jobs s’exécuteront en ligne, un après l’autre, sans worker.',
        'dirs_overlap' => 'Les répertoires source et cible se chevauchent sur le même disque — les variantes sont ignorées comme sources, mais pensez à les séparer (p. ex. images vs images-responsive).',
        'spacer_filenames' => 'Les noms des images sources ne doivent pas contenir le caractère séparateur « :spacer » — renommez ces fichiers ou choisissez un autre filename_spacer :',
        'spacer_filenames_more' => '…et :count de plus',
        'select_scope' => 'Que faut-il générer ?',
        'scope_directory' => 'Toutes les images supportées d’un répertoire',
        'scope_file' => 'Un seul fichier',
        'path_label' => 'Chemin de l’image sur le disque source',
        'sizes_label' => 'Largeurs à générer, séparées par des virgules',
        'formats_label' => 'Formats de sortie à générer, séparés par des virgules',
        'force_label' => 'Régénérer les variantes qui existent déjà sur le disque cible ?',
    ],

    'sync' => [
        'direction_conflict' => 'Utilisez --push ou --pull, pas les deux.',
        'select_direction' => 'Quelle direction faut-il synchroniser ?',
        'direction_push' => 'Push — envoyer la copie de travail vers le disque distant',
        'direction_pull' => 'Pull — télécharger les fichiers distants dans la copie de travail',
        'local_disk_push' => 'Quel disque local contient la copie de travail ?',
        'local_disk_pull' => 'Quel disque local doit recevoir la copie de travail ?',
        'remote_disk' => 'Quel disque distant faut-il synchroniser ?',
        'pushing' => ':directory : envoi [:local] → [:remote]',
        'pulling' => ':directory : réception [:remote] → [:local]',
        'up_to_date' => 'Tout est déjà à jour.',
        'would_transfer' => '{1} 1 fichier serait transféré.|[2,*] :count fichiers seraient transférés.',
        'confirm' => '{1} Transférer ce fichier ?|[2,*] Transférer ces :count fichiers ?',
        'aborted' => 'Abandonné — rien n’a été transféré.',
        'transferred' => '{1} 1 fichier transféré.|[2,*] :count fichiers transférés.',
        'engine_flysystem' => 'Utilisation du moteur flysystem.',
        'engine_rclone' => 'Utilisation du moteur rclone.',
        'rclone_missing' => 'Le binaire rclone n’est pas installé ou n’est pas dans le PATH.',
        'rclone_requires_s3' => 'rclone requiert un disque local et un disque s3 — le repli est impossible avec --engine=rclone.',
        'unknown_engine' => 'Moteur inconnu [:engine] — utilisez rclone ou flysystem.',
    ],

    'clean' => [
        'none' => 'Aucune variante désuète trouvée.',
        'would_delete' => '{1} 1 variante désuète serait supprimée.|[2,*] :count variantes désuètes seraient supprimées.',
        'confirm' => '{1} Supprimer cette variante désuète ?|[2,*] Supprimer ces :count variantes désuètes ?',
        'deleted' => '{1} 1 variante désuète supprimée.|[2,*] :count variantes désuètes supprimées.',
    ],

    'delete' => [
        'path_label' => 'Chemin de l’image source sur le disque source',
        'path_required' => 'Un chemin d’image source est requis.',
        'not_supported' => '[:path] n’est pas une image source supportée.',
        'nothing_found' => 'Rien trouvé pour [:path].',
        'manifest_entry' => 'entrée du manifeste de dimensions',
        'would_delete' => '{0} Aucun fichier ne serait supprimé.|[1] 1 fichier serait supprimé.|[2,*] :count fichiers seraient supprimés.',
        'confirm' => '{0} Supprimer l’image source ?|[1] Supprimer l’image source et 1 fichier associé ?|[2,*] Supprimer l’image source et :count fichiers associés ?',
        'deleted' => '{0} Aucun fichier supprimé.|[1] 1 fichier supprimé.|[2,*] :count fichiers supprimés.',
    ],

    'install' => [
        'after_publish' => 'Après avoir configuré le répertoire scss dans « config/responsive-image-craft.php »'
            ."\n".'lancez php artisan vendor:publish --tag=responsive-image-craft-scss',
    ],

];
