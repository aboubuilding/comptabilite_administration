@foreach ($def['champs'] as $nom => $c)
    <x-champ :nom="$nom" :libelle="$c['libelle']" :type="$c['type'] ?? 'text'" :options="$c['options'] ?? null"
             :valeur="$element ? $element->{$nom} : (in_array($nom, ['actif']) ? 1 : null)"
             :requis="in_array('required', $c['regles'], true)" />
@endforeach
