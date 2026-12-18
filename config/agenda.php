<?php

/*
 * Agenda di M 3.5 (Max): i clienti chiedono un appuntamento da /appuntamento, Max conferma o rifiuta.
 * Orari decisi da Max il 18/12/2026: dal lunedì al sabato, dalle 17 alle 20, un'ora ciascuno; domenica chiuso.
 * Il calendario di Max (Google, iPhone, Outlook) si abbona al link .ics con HUB_AGENDA_ICS_TOKEN.
 */
return [
    'giorni' => [1, 2, 3, 4, 5, 6],                       // 1 = lunedì … 6 = sabato (7 = domenica: chiuso)
    'dalle' => env('HUB_AGENDA_DALLE', '17:00'),
    'alle' => env('HUB_AGENDA_ALLE', '20:00'),
    'durata_minuti' => (int) env('HUB_AGENDA_DURATA', 60),
    'giorni_avanti' => (int) env('HUB_AGENDA_GIORNI', 21),  // fin dove si può prenotare
    'preavviso_ore' => (int) env('HUB_AGENDA_PREAVVISO', 12),
    'fuso' => 'Europe/Rome',
    'ics_token' => env('HUB_AGENDA_ICS_TOKEN'),          // segreto del link .ics; vuoto = link spento
    'richieste_aperte_per_email' => 3,
];
