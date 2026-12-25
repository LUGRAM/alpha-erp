<?php

/*
 * Messages des règles employées par les formulaires de l'application (connexion, profil, paramètres…).
 * Une règle absente d'ici prend le message anglais du framework (fallback_locale) : ajoutez-la ici
 * quand un écran l'emploie.
 */
return [
    'array' => 'Le champ :attribute doit être une liste.',
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'current_password' => 'Le mot de passe est incorrect.',
    'date' => 'Le champ :attribute doit être une date valide.',
    'date_format' => 'Le champ :attribute doit être une date au format :format.',
    'decimal' => 'Le champ :attribute doit avoir :decimal décimales.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'exists' => 'La valeur du champ :attribute est inconnue.',
    'in' => 'La valeur du champ :attribute n\'est pas permise.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'lowercase' => 'Le champ :attribute doit être en minuscules.',
    'max' => [
        'array' => 'Le champ :attribute ne doit pas contenir plus de :max éléments.',
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'numeric' => 'Le champ :attribute doit être un nombre.',
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'unique' => 'Cette valeur du champ :attribute est déjà utilisée.',
    'uuid' => 'Le champ :attribute doit être un identifiant valide.',

    'attributes' => [
        'current_password' => 'mot de passe actuel',
        'email' => 'adresse e-mail',
        'form.email' => 'adresse e-mail',
        'form.password' => 'mot de passe',
        'name' => 'nom',
        'password' => 'mot de passe',
        'password_confirmation' => 'confirmation du mot de passe',
    ],
];
