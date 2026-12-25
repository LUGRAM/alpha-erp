<?php

it('fait du tableau de bord la page d\'accueil', function () {
    $this->get('/')->assertRedirect('/tableau-de-bord');
});
