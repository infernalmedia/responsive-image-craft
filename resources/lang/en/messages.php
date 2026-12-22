<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Console messages — responsive-image-craft
    |--------------------------------------------------------------------------
    |
    | User-facing strings for the package Artisan commands. Disk names, file
    | paths and config keys stay untranslated inside the messages.
    |
    */

    'common' => [
        'aborted' => 'Aborted — nothing was deleted.',
        'invalid_path' => 'The path [:path] must stay inside its disk.',
        'yes' => 'yes',
        'no' => 'no',
    ],

    'prompts' => [
        'source_disk' => 'Which disk contains the source images?',
        'source_disk_single' => 'Which disk contains the source image?',
        'target_disk' => 'Which disk contains the generated variants?',
        'source_directory' => 'Which directory on the source disk should be scanned?',
        'target_directory' => 'Which directory on the target disk should be scanned?',
        'on_disk' => 'on :disk',
    ],

    'menu' => [
        'unknown_task' => 'Unknown task [:task].',
        'non_interactive' => 'This command is interactive — call a task directly instead:',
        'select_label' => 'What do you want to do?',
        'tasks' => [
            'generate' => 'Generate responsive image variants',
            'sync' => 'Synchronize media with a remote disk',
            'clean' => 'Clean up stale variants',
            'delete-source' => 'Delete a source image and its variants',
            'check' => 'Check configuration',
            'quit' => 'Quit',
        ],
        'push_confirm' => 'Push the files to the remote disk?',
        'check' => [
            'title' => 'Checking configuration…',
            'disk_configured' => ':key [:disk] is a configured filesystem disk',
            'disk_not_configured' => ':key [:disk] is not a configured filesystem disk',
            'disk_has_url' => ':key [:disk] has a url — rendered URLs will be prefixed',
            'disk_no_url' => ':key [:disk] has no url — rendering will throw InvalidDiskException',
            'manifest_writable' => 'dimensions manifest [:manifest] is writable',
            'manifest_not_writable' => 'dimensions manifest [:manifest] is not writable',
            'rclone_found' => 'rclone binary found at [:binary] — the fast sync engine will be used',
            'rclone_not_found' => 'rclone binary not found — sync will fall back to the flysystem engine',
            'dirs_overlap' => 'source and target directories overlap on the same disk — variants are skipped as sources, but separate the directories for clarity',
            'enabled' => '  responsive images enabled: :state',
        ],
    ],

    'generate' => [
        'none_found' => 'No supported image found.',
        'generated_count' => '{1} 1 responsive image generated successfully from|[2,*] :count responsive images generated successfully from',
        'treated_count' => '{1} 1 source image!|[2,*] :count source images!',
        'skipped' => '{1} 1 image skipped (already generated — use --force to regenerate).|[2,*] :count images skipped (already generated — use --force to regenerate).',
        'errors' => '{1} 1 image has errors! See images-log.json on the target disk.|[2,*] :count images have errors! See images-log.json on the target disk.',
        'would_process' => '{1} 1 image would be processed.|[2,*] :count images would be processed.',
        'dispatched' => '{1} 1 image generation job dispatched to the [:queue] queue.|[2,*] :count image generation jobs dispatched to the [:queue] queue.',
        'select_mode' => 'How should the images be processed?',
        'mode_process' => 'Process them now',
        'mode_dry_run' => 'Dry run — list the files that would be generated',
        'mode_queue' => 'Dispatch one job per image to a queue',
        'queue_label' => 'Which queue should the jobs run on?',
        'queue_sync_notice' => 'The queue connection is "sync": jobs will run inline, one after another, without a worker.',
        'dirs_overlap' => 'Source and target directories overlap on the same disk — variants are skipped as sources, but consider separating them (e.g. images vs images-responsive).',
        'spacer_filenames' => 'Source image filenames must not contain the spacer character ":spacer" — rename these files or pick a different filename_spacer:',
        'spacer_filenames_more' => '…and :count more',
        'select_scope' => 'What should be generated?',
        'scope_directory' => 'Every supported image in a directory',
        'scope_file' => 'A single file',
        'path_label' => 'Path to the image on the source disk',
        'sizes_label' => 'Widths to generate, comma-separated',
        'formats_label' => 'Output formats to generate, comma-separated',
        'force_label' => 'Regenerate variants that already exist on the target disk?',
    ],

    'sync' => [
        'direction_conflict' => 'Use either --push or --pull, not both.',
        'select_direction' => 'Which direction should be synchronized?',
        'direction_push' => 'Push — upload the working copy to the remote disk',
        'direction_pull' => 'Pull — download remote files into the working copy',
        'local_disk_push' => 'Which local disk holds the working copy?',
        'local_disk_pull' => 'Which local disk should receive the working copy?',
        'remote_disk' => 'Which remote disk should be synchronized?',
        'pushing' => ':directory: pushing [:local] → [:remote]',
        'pulling' => ':directory: pulling [:remote] → [:local]',
        'up_to_date' => 'Everything is already up to date.',
        'would_transfer' => '{1} 1 file would be transferred.|[2,*] :count files would be transferred.',
        'confirm' => '{1} Transfer this file?|[2,*] Transfer these :count files?',
        'aborted' => 'Aborted — nothing was transferred.',
        'transferred' => '{1} 1 file transferred.|[2,*] :count files transferred.',
        'engine_flysystem' => 'Using the flysystem engine.',
        'engine_rclone' => 'Using the rclone engine.',
        'rclone_missing' => 'The rclone binary is not installed or not in PATH.',
        'rclone_requires_s3' => 'rclone requires one local disk and one s3 disk — falling back is not possible with --engine=rclone.',
        'unknown_engine' => 'Unknown engine [:engine] — use rclone or flysystem.',
    ],

    'clean' => [
        'none' => 'No stale variant found.',
        'would_delete' => '{1} 1 stale variant would be deleted.|[2,*] :count stale variants would be deleted.',
        'confirm' => '{1} Delete this stale variant?|[2,*] Delete these :count stale variants?',
        'deleted' => '{1} 1 stale variant deleted.|[2,*] :count stale variants deleted.',
    ],

    'delete' => [
        'path_label' => 'Path to the source image on the source disk',
        'path_required' => 'A source image path is required.',
        'not_supported' => '[:path] is not a supported source image.',
        'nothing_found' => 'Nothing found for [:path].',
        'manifest_entry' => 'dimensions manifest entry',
        'would_delete' => '{0} No files would be deleted.|[1] 1 file would be deleted.|[2,*] :count files would be deleted.',
        'confirm' => '{0} Delete the source image?|[1] Delete the source image and 1 related file?|[2,*] Delete the source image and :count related files?',
        'deleted' => '{0} No files deleted.|[1] 1 file deleted.|[2,*] :count files deleted.',
    ],

    'install' => [
        'after_publish' => "After setting scss directory in 'config/responsive-image-craft.php'\nrun php artisan vendor:publish --tag=responsive-image-craft-scss",
    ],

];
