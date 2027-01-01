<?php

namespace App\Services;

use App\Models\Project;
use App\Models\StandardList;
use App\Models\User;
use Illuminate\Support\Collection;

/** Une ligne par projet : l'état de sa Liste Standard et ce qu'il faut faire. La même pour le site et le téléphone. */
class StandardListOverview
{
    /** L'ordre des groupes : ce qui demande une action passe en premier. */
    private const GROUPS = ['todo', 'none', 'current'];

    public function __construct(private UserScopeService $scopes, private StandardListGenerationService $generator) {}

    /** Les projets de la personne, rangés par état. */
    public function rows(User $user): Collection
    {
        $projects = $this->scopes->projects($user)->withCount('healthFacilities')->orderBy('name')->get();
        $lists = StandardList::where('scope_type', 'project')->whereIn('scope_id', $projects->pluck('id'))
            ->with(['versions' => fn ($query) => $query->withCount('products')->latest('version_number')])
            ->get()->keyBy('scope_id');

        return $projects
            ->map(fn (Project $project) => $this->row(
                $project,
                $lists->get($project->id),
                $this->generator->stateOf($project, $lists->get($project->id)),
                $user->can('configure', $project),
            ))
            ->sortBy(fn (array $row) => array_search($row['group'], self::GROUPS, true))
            ->values();
    }

    /** Une ligne : le projet, sa liste, son état, son groupe et la version en vigueur. */
    public function row(Project $project, ?StandardList $list, string $state, bool $canManage): array
    {
        $group = match ($state) {
            'draft', 'outdated' => 'todo',
            'current' => 'current',
            default => 'none',
        };

        return [
            'project' => $project,
            'list' => $list,
            'state' => $state,
            'group' => $group,
            'version' => $list?->versions->firstWhere('status', 'published'),
            'canManage' => $canManage,
        ];
    }
}
