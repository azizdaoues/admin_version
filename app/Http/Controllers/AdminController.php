<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class AdminController extends Controller
{
    public function index()
    {
        // Récupérer les données avec les jointures
        $tenantProjects = DB::table('tenant_projects')
            ->join('tenants', 'tenant_projects.tenant_id', '=', 'tenants.id')
            ->join('projets', 'tenant_projects.projet_id', '=', 'projets.id')
            ->select(
                'tenant_projects.id',
                'tenants.id as tenant_id',
                'tenants.name as tenant_name',
                'tenants.email as tenant_email',
                'tenants.subscription_expire_at as tenant_subscription_expire_at',
                'tenant_projects.subscription_expire_at as project_subscription_expire_at',
                'tenant_projects.current_commit_hash',
                'projets.nom_projet',
                'projets.lien_git',
                'tenant_projects.created_at',
                'tenant_projects.updated_at',
                'tenant_projects.mise_a_jour_at'
            )
            ->orderBy('tenant_projects.created_at', 'desc')
            ->get();

        // Collecter toutes les URLs Git uniques
        $gitUrls = $tenantProjects->pluck('lien_git')->filter()->unique()->values();
        
        // Récupérer tous les commits distants en parallèle (avec timeout réduit)
        $remoteHashes = $this->getMultipleLatestCommitHashes($gitUrls->toArray());

        // Pour chaque projet, assigner les informations de commit
        foreach ($tenantProjects as $project) {
            // Hash du commit stocké en base (local/actuel)
            $localHash = $project->current_commit_hash;
            
            // Hash du dernier commit distant (depuis le cache)
            $remoteHash = $remoteHashes[$project->lien_git] ?? null;
            
            // Ajouter les informations au projet
            $project->local_commit_hash = $localHash;
            $project->remote_commit_hash = $remoteHash;
            $project->is_up_to_date = ($localHash && $remoteHash && $localHash === $remoteHash);
            $project->has_git_info = ($localHash || $remoteHash);
        }

        return view('welcome', compact('tenantProjects'));
    }

    /**
     * Créer un nouveau projet
     */
    public function storeProject(Request $request)
    {
        Log::info('=== DÉBUT AdminController@storeProject ===');

        // DEBUG DÉTAILLÉ
        Log::info('Données de la requête', [
            'method' => $request->method(),
            'url' => $request->url(),
            'all_input' => $request->all(),
            'input_nom_projet' => $request->input('nom_projet'),
            'input_lien_git' => $request->input('lien_git'),
            'input_description' => $request->input('description'),
            'has_nom_projet' => $request->has('nom_projet'),
            'has_lien_git' => $request->has('lien_git'),
            'filled_nom_projet' => $request->filled('nom_projet'),
            'filled_lien_git' => $request->filled('lien_git'),
            'content_type' => $request->header('Content-Type'),
            'raw_input' => $request->getContent()
        ]);

        try {
            Log::info('Début de la validation des données');

            // Version simplifiée de la validation
            $rules = [
                'nom_projet' => 'required|string|max:255',
                'lien_git' => 'required|string|max:500',
                'description' => 'nullable|string|max:1000'
            ];

            $messages = [
                'nom_projet.required' => 'Le nom du projet est obligatoire.',
                'lien_git.required' => 'Le lien Git est obligatoire.',
            ];

            $validator = \Validator::make($request->all(), $rules, $messages);

            if ($validator->fails()) {
                Log::error('Validation échouée', [
                    'errors' => $validator->errors()->toArray(),
                    'input_data' => $request->all()
                ]);
                return redirect()->back()
                    ->withErrors($validator->errors())
                    ->withInput();
            }

            Log::info('Validation réussie, insertion en base de données');

            // Insertion du projet
            $projectId = DB::table('projets')->insertGetId([
                'nom_projet' => $request->nom_projet,
                'lien_git' => $request->lien_git,
                'description' => $request->description,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            Log::info("Projet créé avec succès", [
                'project_id' => $projectId,
                'nom_projet' => $request->nom_projet
            ]);

            Log::info('=== FIN AdminController@storeProject (succès) ===');
            return redirect()->back()->with('success', "Projet '{$request->nom_projet}' créé avec succès !");

        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@storeProject ===', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);
            return redirect()->back()
                ->withInput()
                ->with('error', 'Une erreur est survenue: ' . $e->getMessage());
        }
    }

    public function update($id)
    {
        Log::info('=== DÉBUT AdminController@update ===', ['id' => $id]);

        try {
            Log::info('Récupération des informations du projet');

            // Récupérer les informations du projet ET du tenant
            $projectInfo = DB::table('tenant_projects')
                ->join('projets', 'tenant_projects.projet_id', '=', 'projets.id')
                ->join('tenants', 'tenant_projects.tenant_id', '=', 'tenants.id')
                ->select(
                    'projets.nom_projet',
                    'projets.lien_git',
                    'tenants.name as tenant_name'
                )
                ->where('tenant_projects.id', $id)
                ->first();

            if (!$projectInfo) {
                Log::warning('Projet non trouvé', ['id' => $id]);
                return redirect()->back()->with('error', 'Projet non trouvé !');
            }

            Log::info('Informations du projet récupérées', [
                'nom_projet' => $projectInfo->nom_projet,
                'tenant_name' => $projectInfo->tenant_name,
                'lien_git' => $projectInfo->lien_git
            ]);

            Log::info('Exécution du script de mise à jour');

            $scriptPath = '/usr/local/bin/update_project.sh';
            $result = $this->runUpdateScript(
                $scriptPath,
                $projectInfo->tenant_name,
                $projectInfo->nom_projet,
                $projectInfo->lien_git
            );

            Log::info('Résultat du script', $result);

            if ($result['success']) {
                Log::info('Script exécuté avec succès, récupération du nouveau commit hash');

                // Récupérer le nouveau commit hash depuis le dépôt distant
                $newCommitHash = $this->getSingleLatestCommitHash($projectInfo->lien_git);
                
                Log::info('Nouveau commit hash récupéré', ['new_hash' => $newCommitHash]);

                // Mettre à jour les timestamps et le commit hash
                $updateData = [
                    'updated_at' => now(),
                    'mise_a_jour_at' => now()
                ];

                // Ajouter le commit hash si disponible
                if ($newCommitHash) {
                    $updateData['current_commit_hash'] = $newCommitHash;
                    Log::info('Commit hash ajouté aux données de mise à jour');
                }

                DB::table('tenant_projects')
                    ->where('id', $id)
                    ->update($updateData);

                Log::info('=== FIN AdminController@update (succès) ===');
                return redirect()->back()->with('success', 'Projet mis à jour avec succès !');
            } else {
                Log::error('Échec du script de mise à jour', $result);
                return redirect()->back()->with('error', 'Erreur lors de la mise à jour : ' . $result['error']);
            }
        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@update ===', [
                'id' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return redirect()->back()->with('error', 'Une erreur est survenue lors de la mise à jour.');
        }
    }

    /**
     * Renouveler l'abonnement d'un tenant
     */
    public function renewSubscription(Request $request, $tenantId)
    {
        Log::info('=== DÉBUT AdminController@renewSubscription ===', [
            'tenant_id' => $tenantId,
            'request_data' => $request->all()
        ]);

        try {
            Log::info('Validation des données de renouvellement');

            $request->validate([
                'subscription_expire_at' => 'required|date|after:today'
            ], [
                'subscription_expire_at.required' => 'La date d\'expiration est requise.',
                'subscription_expire_at.date' => 'La date d\'expiration doit être une date valide.',
                'subscription_expire_at.after' => 'La date d\'expiration doit être supérieure à aujourd\'hui.'
            ]);

            Log::info('Validation réussie, récupération du tenant');

            // Récupérer les informations du tenant
            $tenant = DB::table('tenants')->where('id', $tenantId)->first();

            if (!$tenant) {
                Log::error("Tenant non trouvé", ['tenant_id' => $tenantId]);
                return redirect()->back()->with('error', 'Tenant non trouvé !');
            }

            Log::info('Tenant trouvé', ['tenant_name' => $tenant->name]);
            Log::info('Mise à jour de la date d\'expiration');

            // Mettre à jour la date d'expiration
            DB::table('tenants')
                ->where('id', $tenantId)
                ->update([
                    'subscription_expire_at' => $request->subscription_expire_at,
                    'updated_at' => now()
                ]);

            Log::info("Abonnement renouvelé avec succès", [
                'tenant_name' => $tenant->name,
                'new_expiration' => $request->subscription_expire_at
            ]);

            Log::info('=== FIN AdminController@renewSubscription (succès) ===');
            return redirect()->back()->with('success', "Abonnement du tenant '{$tenant->name}' renouvelé avec succès jusqu'au " .
                Carbon::parse($request->subscription_expire_at)->format('d/m/Y'));

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Erreur de validation lors du renouvellement', [
                'errors' => $e->errors(),
                'tenant_id' => $tenantId
            ]);
            return redirect()->back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@renewSubscription ===', [
                'tenant_id' => $tenantId,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return redirect()->back()->with('error', 'Une erreur est survenue lors du renouvellement de l\'abonnement: ' . $e->getMessage());
        }
    }

    /**
     * Prolonger l'abonnement d'un tenant (raccourci pour +1 mois)
     */
    public function extendSubscription($tenantId)
    {
        Log::info('=== DÉBUT AdminController@extendSubscription ===', ['tenant_id' => $tenantId]);

        try {
            Log::info('Récupération des informations du tenant');

            // Récupérer les informations du tenant
            $tenant = DB::table('tenants')->where('id', $tenantId)->first();

            if (!$tenant) {
                Log::error('Tenant non trouvé', ['tenant_id' => $tenantId]);
                return redirect()->back()->with('error', 'Tenant non trouvé !');
            }

            Log::info('Tenant trouvé, calcul de la nouvelle date', [
                'tenant_name' => $tenant->name,
                'current_expiration' => $tenant->subscription_expire_at
            ]);

            // Calculer la nouvelle date d'expiration (ajouter 1 mois)
            $currentExpiration = $tenant->subscription_expire_at ?
                Carbon::parse($tenant->subscription_expire_at) :
                Carbon::now();

            // Si l'abonnement est déjà expiré, partir de maintenant
            if ($currentExpiration->isPast()) {
                $newExpiration = Carbon::now()->addMonth();
                Log::info('Abonnement expiré, nouvelle date basée sur maintenant');
            } else {
                $newExpiration = $currentExpiration->addMonth();
                Log::info('Abonnement valide, ajout d\'un mois');
            }

            Log::info('Nouvelle date calculée', ['new_expiration' => $newExpiration]);

            // Mettre à jour la date d'expiration
            DB::table('tenants')
                ->where('id', $tenantId)
                ->update([
                    'subscription_expire_at' => $newExpiration,
                    'updated_at' => now()
                ]);

            Log::info("Abonnement prolongé avec succès", [
                'tenant_name' => $tenant->name,
                'new_expiration' => $newExpiration
            ]);

            Log::info('=== FIN AdminController@extendSubscription (succès) ===');
            return redirect()->back()->with('success', "Abonnement du tenant '{$tenant->name}' prolongé d'un mois jusqu'au " .
                $newExpiration->format('d/m/Y'));

        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@extendSubscription ===', [
                'tenant_id' => $tenantId,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return redirect()->back()->with('error', 'Une erreur est survenue lors de la prolongation de l\'abonnement.');
        }
    }

    /**
     * Renouveler l'abonnement d'un projet spécifique (dans tenant_projects)
     */
    public function renewProjectSubscription(Request $request, $id)
    {
        Log::info('=== DÉBUT AdminController@renewProjectSubscription ===', [
            'project_id' => $id,
            'request_data' => $request->all()
        ]);

        try {
            Log::info('Validation des données');

            $request->validate([
                'subscription_expire_at' => 'required|date|after:today'
            ], [
                'subscription_expire_at.required' => 'La date d\'expiration est requise.',
                'subscription_expire_at.date' => 'La date d\'expiration doit être une date valide.',
                'subscription_expire_at.after' => 'La date d\'expiration doit être supérieure à aujourd\'hui.'
            ]);

            Log::info('Validation réussie, récupération des informations du projet');

            // Récupérer les infos du projet
            $projectInfo = DB::table('tenant_projects')
                ->join('tenants', 'tenant_projects.tenant_id', '=', 'tenants.id')
                ->join('projets', 'tenant_projects.projet_id', '=', 'projets.id')
                ->select(
                    'tenant_projects.subscription_expire_at',
                    'tenants.name as tenant_name',
                    'projets.nom_projet'
                )
                ->where('tenant_projects.id', $id)
                ->first();

            if (!$projectInfo) {
                Log::error('Projet non trouvé', ['project_id' => $id]);
                return redirect()->back()->with('error', 'Projet non trouvé !');
            }

            Log::info('Projet trouvé', [
                'tenant_name' => $projectInfo->tenant_name,
                'nom_projet' => $projectInfo->nom_projet
            ]);

            Log::info('Mise à jour de l\'abonnement du projet');

            // Mettre à jour le champ subscription_expire_at dans tenant_projects
            DB::table('tenant_projects')
                ->where('id', $id)
                ->update([
                    'subscription_expire_at' => $request->subscription_expire_at,
                    'updated_at' => now()
                ]);

            Log::info("Abonnement du projet renouvelé avec succès", [
                'project_id' => $id,
                'tenant' => $projectInfo->tenant_name,
                'projet' => $projectInfo->nom_projet,
                'new_expiration' => $request->subscription_expire_at
            ]);

            Log::info('=== FIN AdminController@renewProjectSubscription (succès) ===');
            return redirect()->back()->with('success', "Abonnement du projet '{$projectInfo->nom_projet}' renouvelé avec succès jusqu'au " .
                Carbon::parse($request->subscription_expire_at)->format('d/m/Y'));

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Erreur de validation', [
                'errors' => $e->errors(),
                'project_id' => $id
            ]);
            return redirect()->back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@renewProjectSubscription ===', [
                'project_id' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return redirect()->back()->with('error', 'Erreur lors du renouvellement : ' . $e->getMessage());
        }
    }

    /**
     * Obtenir le statut d'un projet (pour debug/monitoring)
     */
    public function getProjectStatus($id)
    {
        Log::info('=== DÉBUT AdminController@getProjectStatus ===', ['project_id' => $id]);

        try {
            Log::info('Récupération des informations du projet');

            $projectInfo = DB::table('tenant_projects')
                ->join('projets', 'tenant_projects.projet_id', '=', 'projets.id')
                ->join('tenants', 'tenant_projects.tenant_id', '=', 'tenants.id')
                ->select(
                    'projets.nom_projet',
                    'tenants.name as tenant_name',
                    'tenant_projects.updated_at',
                    'tenant_projects.current_commit_hash'
                )
                ->where('tenant_projects.id', $id)
                ->first();

            if (!$projectInfo) {
                Log::error('Projet non trouvé pour getProjectStatus', ['project_id' => $id]);
                return response()->json(['error' => 'Projet non trouvé'], 404);
            }

            Log::info('Projet trouvé', [
                'tenant_name' => $projectInfo->tenant_name,
                'nom_projet' => $projectInfo->nom_projet,
                'current_hash' => $projectInfo->current_commit_hash
            ]);

            $response = [
                'tenant' => $projectInfo->tenant_name,
                'project' => $projectInfo->nom_projet,
                'last_update' => $projectInfo->updated_at,
                'current_commit_hash' => $projectInfo->current_commit_hash
            ];

            Log::info('=== FIN AdminController@getProjectStatus (succès) ===', $response);
            return response()->json($response);

        } catch (\Exception $e) {
            Log::error('=== ERREUR dans AdminController@getProjectStatus ===', [
                'project_id' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['error' => 'Erreur lors de la vérification'], 500);
        }
    }

    /**
     * Valider une URL Git (version simplifiée)
     */
    private function validateGitUrl($url)
    {
        Log::info('=== DÉBUT validateGitUrl ===', ['url' => $url]);

        try {
            // Vérification basique : doit être une URL valide
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                Log::warning("URL invalide selon filter_var", ['url' => $url]);
                return false;
            }

            Log::info('URL valide selon filter_var');

            // Vérifier que c'est bien une plateforme Git connue ou contient des mots-clés Git
            $gitPlatforms = [
                'github.com',
                'gitlab.com',
                'bitbucket.org',
                'git@',
                '.git'
            ];

            $urlLower = strtolower($url);
            foreach ($gitPlatforms as $platform) {
                if (strpos($urlLower, $platform) !== false) {
                    Log::info("URL Git validée (contient: {$platform})", ['url' => $url]);
                    return true;
                }
            }

            // Si l'URL contient '//' et semble être un dépôt, on l'accepte
            if (preg_match('/^https?:\/\/[^\/]+\/[^\/]+\/[^\/]+/', $url)) {
                Log::info("URL Git validée (pattern générique)", ['url' => $url]);
                return true;
            }

            Log::warning("URL Git rejetée", ['url' => $url]);
            return false;

        } catch (\Exception $e) {
            Log::error('=== ERREUR dans validateGitUrl ===', [
                'url' => $url,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return true; // En cas d'erreur, on laisse passer
        }
    }

    /**
     * Exécuter le script de mise à jour avec les bons paramètres
     */
    private function runUpdateScript($scriptPath, $tenantName, $projectName, $gitUrl)
    {
        Log::info('=== DÉBUT runUpdateScript ===', [
            'script_path' => $scriptPath,
            'tenant_name' => $tenantName,
            'project_name' => $projectName,
            'git_url' => $gitUrl
        ]);

        try {
            // Vérifier que le script existe
            if (!file_exists($scriptPath)) {
                Log::error('Script de mise à jour non trouvé', ['path' => $scriptPath]);
                return [
                    'success' => false,
                    'error' => 'Script de mise à jour non trouvé : ' . $scriptPath
                ];
            }

            Log::info('Script trouvé, préparation de l\'exécution');

            // Exécuter le script avec les 3 paramètres requis
            Log::info('Exécution du script avec sudo...');

            $result = Process::timeout(300)->run([ // Timeout de 5 minutes
                'sudo',
                $scriptPath,
                $tenantName,    // Paramètre 1: nom du tenant
                $projectName,   // Paramètre 2: nom du projet
                $gitUrl         // Paramètre 3: URL git
            ]);

            Log::info('Script exécuté', [
                'successful' => $result->successful(),
                'output' => $result->output(),
                'error_output' => $result->errorOutput()
            ]);

            if ($result->successful()) {
                Log::info("Script de mise à jour exécuté avec succès");
                return [
                    'success' => true,
                    'output' => $result->output()
                ];
            } else {
                $errorOutput = $result->errorOutput();
                Log::error("Erreur lors de l'exécution du script", [
                    'error_output' => $errorOutput
                ]);
                return [
                    'success' => false,
                    'error' => $errorOutput ?: 'Erreur inconnue lors de l\'exécution du script'
                ];
            }
        } catch (\Exception $e) {
            Log::error('=== ERREUR dans runUpdateScript ===', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Obtenir les hashs des derniers commits de plusieurs dépôts Git en parallèle
     */
    private function getMultipleLatestCommitHashes(array $gitUrls)
    {
        Log::info('=== DÉBUT getMultipleLatestCommitHashes ===', [
            'urls_count' => count($gitUrls),
            'urls' => $gitUrls
        ]);

        $results = [];

        try {
            // Créer toutes les commandes en parallèle avec timeout réduit
            $commands = [];
            foreach ($gitUrls as $gitUrl) {
                if ($gitUrl) {
                    $commands[$gitUrl] = [
                        'git', 'ls-remote', $gitUrl, 'HEAD'
                    ];
                }
            }

            Log::info('Exécution de ' . count($commands) . ' commandes git ls-remote en parallèle');

            // Exécuter toutes les commandes avec un timeout réduit
            foreach ($commands as $gitUrl => $command) {
                try {
                    $result = Process::timeout(10)->run($command); // Timeout réduit à 10 secondes

                    if ($result->successful()) {
                        $output = trim($result->output());
                        $parts = explode("\t", $output);
                        $hash = $parts[0] ?? null;
                        
                        if ($hash) {
                            $results[$gitUrl] = $hash;
                            Log::info('Hash récupéré avec succès', [
                                'git_url' => $gitUrl,
                                'hash' => substr($hash, 0, 8) . '...'
                            ]);
                        }
                    } else {
                        Log::warning('Échec de récupération du hash', [
                            'git_url' => $gitUrl,
                            'error' => $result->errorOutput()
                        ]);
                        $results[$gitUrl] = null;
                    }
                } catch (\Exception $e) {
                    Log::error('Erreur lors de la récupération du hash', [
                        'git_url' => $gitUrl,
                        'error' => $e->getMessage()
                    ]);
                    $results[$gitUrl] = null;
                }
            }

            Log::info('=== FIN getMultipleLatestCommitHashes ===', [
                'successful_count' => count(array_filter($results)),
                'total_count' => count($results)
            ]);

            return $results;

        } catch (\Exception $e) {
            Log::error('=== ERREUR dans getMultipleLatestCommitHashes ===', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            // Retourner un tableau avec des valeurs null en cas d'erreur
            return array_fill_keys($gitUrls, null);
        }
    }

    /**
     * Obtenir le hash du dernier commit d'un dépôt Git (version simple pour un seul dépôt)
     */
    private function getSingleLatestCommitHash($gitUrl)
    {
        Log::info('=== DÉBUT getSingleLatestCommitHash ===', ['git_url' => $gitUrl]);

        try {
            Log::info('Exécution de git ls-remote');

            // Commande pour obtenir le dernier commit sans cloner le dépôt
            $result = Process::timeout(10)->run([
                'git', 'ls-remote', $gitUrl, 'HEAD'
            ]);

            Log::info('Commande git ls-remote exécutée', [
                'successful' => $result->successful(),
                'output' => $result->output(),
                'error_output' => $result->errorOutput()
            ]);

            if ($result->successful()) {
                $output = trim($result->output());
                Log::info('Sortie brute de git ls-remote', ['output' => $output]);

                // Le format est : "hash\tHEAD"
                $parts = explode("\t", $output);
                $hash = $parts[0] ?? null;

                Log::info('Hash extrait', ['hash' => $hash]);
                return $hash;
            }

            Log::warning("Impossible d'obtenir le hash du commit distant", [
                'git_url' => $gitUrl,
                'error_output' => $result->errorOutput()
            ]);
            return null;
        } catch (\Exception $e) {
            Log::error('=== ERREUR dans getSingleLatestCommitHash ===', [
                'git_url' => $gitUrl,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return null;
        }
    }
}
