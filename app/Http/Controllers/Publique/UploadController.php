<?php

namespace App\Http\Controllers\Publique;

use App\Http\Controllers\Controller;
use App\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dépôt provisoire d'un fichier, avant l'envoi du formulaire (barre de progression, reprise possible). */
class UploadController extends Controller
{
    public function store(Request $request, DocumentService $documents): JsonResponse
    {
        $request->validate(['file' => DocumentService::fileRules()], [
            'file.max' => 'Le fichier est trop lourd ('.(DocumentService::maxKilobytes() / 1024).' Mo au maximum).',
            'file.mimes' => 'Format non accepté. Formats acceptés : PDF, JPG, PNG, Word.',
            'file.uploaded' => 'L\'envoi du fichier a échoué. Réessayez.',
        ]);
        $temp = $documents->storeTemporary($request->file('file'), $request->ip());

        return response()->json(['token' => $temp->token, 'name' => $temp->original_name, 'size' => $temp->size]);
    }
}
