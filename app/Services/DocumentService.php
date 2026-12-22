<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Exceptions\BusinessRuleException;
use App\Models\Candidate;
use App\Models\Document;
use App\Models\Setting;
use App\Models\TempUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Fichiers des candidats : toujours sur le disque privé, types et tailles contrôlés. */
class DocumentService
{
    /** Extensions acceptées (le contenu réel du fichier est vérifié, pas seulement son nom). */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

    public static function maxKilobytes(): int
    {
        return (int) Setting::get('taille_max_fichier_mo') * 1024;
    }

    /** @return array<int, string> règles de validation d'un fichier candidat */
    public static function fileRules(): array
    {
        return ['required', 'file', 'mimes:'.implode(',', self::EXTENSIONS), 'max:'.self::maxKilobytes()];
    }

    /** Dépôt provisoire : le fichier est envoyé avant le formulaire, pour résister aux coupures. */
    public function storeTemporary(UploadedFile $file, ?string $ip = null): TempUpload
    {
        $token = Str::random(48);
        $path = $file->storeAs('tmp', $token.'.'.strtolower($file->extension() ?: $file->getClientOriginalExtension()), 'local');

        return TempUpload::query()->create([
            'token' => $token,
            'path' => $path,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 180, ''),
            'mime' => (string) $file->getMimeType(),
            'size' => $file->getSize(),
            'ip' => $ip,
        ]);
    }

    /** Transforme un dépôt provisoire en document définitif. */
    public function fromTemporary(string $token, DocumentType $type, ?Candidate $candidate = null): Document
    {
        $temp = TempUpload::query()->where('token', $token)->first();
        if (! $temp || ! Storage::disk('local')->exists($temp->path)) {
            throw new BusinessRuleException('Un fichier joint n\'a pas été retrouvé (il a peut-être expiré). Merci de le renvoyer.');
        }
        $path = 'candidats/'.now()->format('Y/m').'/'.Str::random(40).'.'.pathinfo($temp->path, PATHINFO_EXTENSION);
        Storage::disk('local')->move($temp->path, $path);

        $document = Document::query()->create([
            'candidate_id' => $candidate?->id,
            'type' => $type,
            'original_name' => $temp->original_name,
            'path' => $path,
            'mime' => $temp->mime,
            'size' => $temp->size,
        ]);
        $temp->delete();

        return $document;
    }

    /** Document saisi directement par le RH (dossier papier ou e-mail). */
    public function fromUpload(UploadedFile $file, DocumentType $type): Document
    {
        return $this->fromTemporary($this->storeTemporary($file)->token, $type);
    }

    /**
     * Retire un document du profil. Le fichier est conservé tant qu'une candidature
     * en cours s'y réfère ; il est effacé sinon.
     */
    public function removeFromProfile(Document $document): void
    {
        if ($document->applications()->exists()) {
            $document->update(['candidate_id' => null]);

            return;
        }
        $this->destroy($document);
    }

    public function destroy(Document $document): void
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();
    }

    /** Purge des dépôts provisoires abandonnés. */
    public function purgeTemporary(int $hours = 48): int
    {
        $old = TempUpload::query()->where('created_at', '<', now()->subHours($hours))->get();
        foreach ($old as $temp) {
            Storage::disk('local')->delete($temp->path);
            $temp->delete();
        }

        return $old->count();
    }
}
