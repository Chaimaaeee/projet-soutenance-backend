<!doctype html>
<html lang="fr">
<meta charset="utf-8">
<style>
body { font: 13px "DejaVu Sans"; color: #173754; margin: 40px; }
h1 { font-size: 23px; border-bottom: 2px solid #008899; padding-bottom: 14px; }
h2 { margin-top:32px; font-size:16px; color:#006877; }
small { color:#52687a; }
</style>
<small>ONEE · Demande n° {{ $demande->id }}</small>
<h1>{{ $demande->conge ? 'Congé validé' : 'Mission validée' }}</h1>
<h2>Agent</h2>
<p>{{ $demande->agent->prenom }} {{ $demande->agent->nom }} · {{ $demande->agent->matricule }}</p>
<h2>Période et objet</h2>
@if ($c = $demande->conge)
<p>{{ $c->type_conge }} du {{ $c->date_debut->format('d/m/Y') }} au {{ $c->date_fin->format('d/m/Y') }}</p>
@elseif ($m = $demande->mission)
<p>{{ $m->objet_mission }}</p>
<p>{{ $m->ville_depart }} → {{ $m->ville_destination }}</p>
<p>Du {{ $m->date_aller->format('d/m/Y') }} au {{ $m->date_retour?->format('d/m/Y') }}</p>
<p>{{ $m->type_transport }} {{ $m->vehicule?->matricule }}</p>
@endif
<h2>Validations</h2>
@foreach ($demande->validations as $validation)
<p>{{ $validation->responsable?->agent?->prenom }} {{ $validation->responsable?->agent?->nom }} · {{ $validation->date_decision?->format('d/m/Y') }}</p>
@endforeach
<hr><small>Récapitulatif généré le {{ now()->format('d/m/Y') }}. Document non signé.</small>
</html>
