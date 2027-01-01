<?php

declare(strict_types=1);

namespace Belsign;

use RuntimeException;
use ZipArchive;

/** PDF signes d'une selection de documents : noms lisibles et archive ZIP. */
final class DocumentArchive
{
    /**
     * Fichiers PDF des documents, sous un nom date_client_nom_prenom unique.
     *
     * @return array<string,array{path:string,id:int}>
     */
    public static function files(array $documents): array
    {
        $dir = realpath(Storage::root() . '/pdfs');
        $models = [];
        $files = [];

        foreach ($documents as $document) {
            $path = (string) ($document['pdf_path'] ?? '');

            if ($path === '' || $dir === false || !is_file($path) || !str_starts_with((string) realpath($path), $dir . DIRECTORY_SEPARATOR)) {
                continue;
            }

            $model = $models[$document['model_id']] ??= ModelRepository::find((int) $document['model_id']);

            if ($model === null) {
                continue;
            }

            $base = substr(DocumentPresenter::downloadName($document, $model), 0, -4);
            $name = $base . '.pdf';

            for ($i = 2; isset($files[$name]); $i++) {
                $name = $base . '_' . $i . '.pdf';
            }

            $files[$name] = ['path' => $path, 'id' => (int) $document['id']];
        }

        return $files;
    }

    /**
     * Archive temporaire, effacee a la fin de la requete meme si le
     * telechargement est interrompu.
     *
     * @param array<string,array{path:string,id:int}> $files
     * @param array<string,string> $extra nom => contenu
     */
    public static function zip(array $files, array $extra = [], string $folder = ''): string
    {
        $path = Storage::root() . '/temp/export-' . bin2hex(random_bytes(6)) . '.zip';
        register_shutdown_function(static function () use ($path): void {
            @unlink($path);
        });
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Export : archive impossible a creer.');
        }

        foreach ($extra as $name => $content) {
            $zip->addFromString($name, $content);
        }

        foreach ($files as $name => $file) {
            $zip->addFile($file['path'], $folder . $name);
        }

        if (!$zip->close()) {
            throw new RuntimeException('Export : archive impossible a ecrire (espace disque ?).');
        }

        return $path;
    }
}
