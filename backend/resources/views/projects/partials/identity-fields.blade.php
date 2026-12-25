{{-- AM-110 — Champs d'identité communs aux formulaires de création et de modification.
     En modification, les valeurs du projet priment : old() ne sert qu'à la création,
     car la page contient un formulaire de modification par projet. --}}
@php
    $current = $project ?? null;
    // Lot E2 : on choisit dans une liste. Une ancienne valeur absente de la liste reste proposée, jamais effacée.
    $partner = (string) ($current ? $current->implementing_partner : old('implementing_partner'));
    $partners = collect([$organization?->name, \App\Models\Project::NATIONAL_PROGRAM_DEFAULT_DONOR])
        ->merge($programs->pluck('name'))->filter()->unique();
    $donorCode = (string) ($current ? $current->donor_reference_code : old('donor_reference_code'));
    $donorChoices = $donors->merge($current?->donors ?? [])->unique('id');
    $programCode = (string) ($current ? $current->moh_program_code : old('moh_program_code'));
    $programChoices = $programs->merge($current?->programs ?? [])->unique('id');
@endphp
<label>Organisation / programme de mise en œuvre<select name="implementing_partner"><option value="">Non renseigné</option>@if($partner !== '' && ! $partners->contains($partner))<option value="{{ $partner }}" selected>{{ $partner }} (ancienne valeur)</option>@endif @foreach($partners as $name)<option value="{{ $name }}" @selected($partner === $name)>{{ $name }}</option>@endforeach</select></label>
<label>Statut *<select name="status" required>@foreach(\App\Models\Project::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($current ? $current->status : old('status', 'active')) === $value)>{{ $label }}</option>@endforeach</select></label>
<label>Code bailleur<select name="donor_reference_code" data-code-for="donor_ids[]"><option value="">Non renseigné</option>@if($donorCode !== '' && ! $donorChoices->contains('code', $donorCode))<option value="{{ $donorCode }}" selected>{{ $donorCode }} (ancienne valeur)</option>@endif @foreach($donorChoices as $donor)<option value="{{ $donor->code }}" @selected($donorCode === $donor->code)>{{ $donor->code }} · {{ $donor->name }}</option>@endforeach</select></label>
<label>Code programme du Ministère de la Santé<select name="moh_program_code" data-code-for="program_ids[]"><option value="">Non renseigné</option>@if($programCode !== '' && ! $programChoices->contains('code', $programCode))<option value="{{ $programCode }}" selected>{{ $programCode }} (ancienne valeur)</option>@endif @foreach($programChoices as $program)<option value="{{ $program->code }}" @selected($programCode === $program->code)>{{ $program->code }} · {{ $program->name }}</option>@endforeach</select></label>
<label>Responsable du projet<input name="responsible_name" value="{{ ($current ? $current->responsible_name : old('responsible_name')) }}" maxlength="160"></label>
<label>Contact du responsable<input name="responsible_contact" value="{{ ($current ? $current->responsible_contact : old('responsible_contact')) }}" maxlength="190" placeholder="E-mail ou téléphone"></label>
