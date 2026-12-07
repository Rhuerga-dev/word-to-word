<?php

/*
 * Irregular verbs grouped by pattern family («Verbos irregulares por familias»).
 *
 * Course content: read it with CoursePack::get('verbs.families') / CoursePack::get('verbs.verbs'),
 * so another course can replace it in config/courses.php (the Spanish course sets both to []).
 *
 * families: id 1–8, Spanish name, the pattern, a short trick (Spanish, our own words) and one dialogue line.
 * verbs:    base / past / participle (US English), Spanish meaning, an A2–B1 example where the past or
 *           participle goes between *asterisks*, its Spanish translation and the family id.
 *           'learn' => false = only in the practice game (not in the family table).
 *           'past_alt' / 'participle_alt' = other forms a US dictionary also accepts.
 *           'trap' = a typical mistake, explained in Spanish.
 * Checked by tests/Feature/IrregularVerbsTest.php (every form present, no duplicates, families 1–8).
 */
return [

    // Verbs in one round of the game «¿De qué familia es?» (the clients pick them at random).
    'game_rounds' => 10,

    // Spoken answer: pronunciation score needed to count the past form as said right (0–100).
    'spoken_pass' => 60,

    'families' => [
        [
            'id' => 1, 'name' => 'Los que no cambian', 'pattern' => 'cut → cut → cut',
            'trick' => 'Son cortos y acaban en t (o d): la misma palabra sirve para hoy, ayer y «he …». El tiempo lo da el resto de la frase.',
            'dialogue' => ['en' => 'I *cut* my finger yesterday, but it doesn\'t *hurt* now.', 'es' => 'Ayer me corté el dedo, pero ahora no me duele.'],
        ],
        [
            'id' => 2, 'name' => 'i → a → u', 'pattern' => 'sing → sang → sung',
            'trick' => 'Solo cambia la vocal, como una escalera: i hoy, a ayer, u en «he …». Piensa: «I sing, I sang, I have sung».',
            'dialogue' => ['en' => 'We *sang* all night and *drank* too much coffee.', 'es' => 'Cantamos toda la noche y tomamos demasiado café.'],
        ],
        [
            'id' => 3, 'name' => 'La d se vuelve t', 'pattern' => 'send → sent → sent',
            'trick' => 'Terminan en -nd o -ld: cambia esa d final por t y ya tienes el pasado y el participio.',
            'dialogue' => ['en' => 'I *sent* the money on Friday, and I *spent* the rest on food.', 'es' => 'Mandé el dinero el viernes y gasté el resto en comida.'],
        ],
        [
            'id' => 4, 'name' => 'La ee se acorta', 'pattern' => 'sleep → slept → slept',
            'trick' => 'La «ii» larga se vuelve una «e» corta y casi siempre se pega una t: sleep → slept. Si ya acaba en t, solo se acorta: meet → met.',
            'dialogue' => ['en' => 'I *slept* badly, but I *felt* better after breakfast.', 'es' => 'Dormí mal, pero me sentí mejor después del desayuno.'],
        ],
        [
            'id' => 5, 'name' => 'Suenan «ot»', 'pattern' => 'buy → bought → bought',
            'trick' => 'Da igual cómo se escriban (-ought o -aught): el pasado suena «ot». Si dudas entre «brang» y «brought», es brought.',
            'dialogue' => ['en' => 'I *thought* about it and *bought* the cheaper one.', 'es' => 'Lo pensé y compré el más barato.'],
        ],
        [
            'id' => 6, 'name' => 'ow → ew → own', 'pattern' => 'know → knew → known',
            'trick' => 'Hoy -ow, ayer -ew, y el participio añade una n: known, grown, thrown. Fly hace lo mismo: flew, flown.',
            'dialogue' => ['en' => 'I *knew* her when we were kids; she has *grown* a lot.', 'es' => 'La conocía cuando éramos niños; ha crecido mucho.'],
        ],
        [
            'id' => 7, 'name' => 'Pasado con o, participio con -en', 'pattern' => 'speak → spoke → spoken',
            'trick' => 'Ayer lleva una o (spoke, broke, chose) y el participio es esa misma forma + en (spoken, broken, chosen).',
            'dialogue' => ['en' => 'She *spoke* to the manager, but the machine is still *broken*.', 'es' => 'Ella habló con el gerente, pero la máquina sigue rota.'],
        ],
        [
            'id' => 8, 'name' => 'ear → ore → orn', 'pattern' => 'wear → wore → worn',
            'trick' => 'Hoy -ear, ayer -ore, participio -orn. Dato curioso: «I was born» (nací) viene de bear, «dar a luz».',
            'dialogue' => ['en' => 'I *wore* my old jacket and *tore* the sleeve.', 'es' => 'Me puse mi chaqueta vieja y rompí la manga.'],
        ],
    ],

    'verbs' => [
        // 1 · no change
        ['base' => 'cut', 'past' => 'cut', 'participle' => 'cut', 'es' => 'cortar', 'family' => 1,
            'example' => 'She *cut* the bread into small pieces.', 'example_es' => 'Ella cortó el pan en trozos pequeños.'],
        ['base' => 'put', 'past' => 'put', 'participle' => 'put', 'es' => 'poner', 'family' => 1,
            'example' => 'I *put* my keys on the table last night.', 'example_es' => 'Anoche puse mis llaves en la mesa.'],
        ['base' => 'hit', 'past' => 'hit', 'participle' => 'hit', 'es' => 'golpear', 'family' => 1,
            'example' => 'The ball *hit* the window.', 'example_es' => 'La pelota golpeó la ventana.'],
        ['base' => 'let', 'past' => 'let', 'participle' => 'let', 'es' => 'dejar, permitir', 'family' => 1,
            'example' => 'My boss *let* me leave early on Friday.', 'example_es' => 'Mi jefe me dejó salir temprano el viernes.'],
        ['base' => 'cost', 'past' => 'cost', 'participle' => 'cost', 'es' => 'costar', 'family' => 1,
            'example' => 'The tickets *cost* forty dollars.', 'example_es' => 'Los boletos costaron cuarenta dólares.'],
        ['base' => 'shut', 'past' => 'shut', 'participle' => 'shut', 'es' => 'cerrar', 'family' => 1,
            'example' => 'He *shut* the door because it was cold.', 'example_es' => 'Cerró la puerta porque hacía frío.'],
        ['base' => 'set', 'past' => 'set', 'participle' => 'set', 'es' => 'poner, fijar', 'family' => 1,
            'example' => 'I *set* an alarm for six o\'clock.', 'example_es' => 'Puse una alarma para las seis.'],
        ['base' => 'hurt', 'past' => 'hurt', 'participle' => 'hurt', 'es' => 'doler, lastimar', 'family' => 1,
            'example' => 'My back *hurt* after the long drive.', 'example_es' => 'Me dolía la espalda después del viaje largo.'],
        ['base' => 'quit', 'past' => 'quit', 'participle' => 'quit', 'es' => 'dejar (un trabajo, un hábito)', 'family' => 1, 'learn' => false,
            'example' => 'He *quit* his job last month.', 'example_es' => 'Dejó su trabajo el mes pasado.'],
        ['base' => 'spread', 'past' => 'spread', 'participle' => 'spread', 'es' => 'untar, extender', 'family' => 1, 'learn' => false,
            'example' => 'She *spread* butter on the toast.', 'example_es' => 'Untó mantequilla en el pan tostado.'],

        // 2 · i → a → u
        ['base' => 'sing', 'past' => 'sang', 'participle' => 'sung', 'es' => 'cantar', 'family' => 2,
            'example' => 'We *sang* happy birthday to my grandma.', 'example_es' => 'Le cantamos cumpleaños feliz a mi abuela.'],
        ['base' => 'drink', 'past' => 'drank', 'participle' => 'drunk', 'es' => 'beber, tomar', 'family' => 2,
            'example' => 'I *drank* a glass of water before bed.', 'example_es' => 'Me tomé un vaso de agua antes de dormir.',
            'trap' => 'No es «drought» (eso es «sequía»): drink va con i → a → u: drank, drunk.'],
        ['base' => 'swim', 'past' => 'swam', 'participle' => 'swum', 'es' => 'nadar', 'family' => 2,
            'example' => 'The kids *swam* in the lake all afternoon.', 'example_es' => 'Los niños nadaron en el lago toda la tarde.'],
        ['base' => 'begin', 'past' => 'began', 'participle' => 'begun', 'es' => 'empezar', 'family' => 2,
            'example' => 'The meeting *began* at nine.', 'example_es' => 'La reunión empezó a las nueve.'],
        ['base' => 'ring', 'past' => 'rang', 'participle' => 'rung', 'es' => 'sonar (un teléfono, un timbre)', 'family' => 2,
            'example' => 'The phone *rang* during dinner.', 'example_es' => 'El teléfono sonó durante la cena.'],
        ['base' => 'sink', 'past' => 'sank', 'participle' => 'sunk', 'es' => 'hundirse', 'family' => 2,
            'example' => 'The old boat *sank* near the beach.', 'example_es' => 'El barco viejo se hundió cerca de la playa.'],
        ['base' => 'shrink', 'past' => 'shrank', 'participle' => 'shrunk', 'es' => 'encoger', 'family' => 2, 'past_alt' => ['shrunk'],
            'example' => 'My T-shirt *shrank* in the dryer.', 'example_es' => 'Mi camiseta se encogió en la secadora.'],
        ['base' => 'stink', 'past' => 'stank', 'participle' => 'stunk', 'es' => 'apestar', 'family' => 2, 'learn' => false, 'past_alt' => ['stunk'],
            'example' => 'The kitchen *stank* of fish.', 'example_es' => 'La cocina apestaba a pescado.'],
        ['base' => 'spring', 'past' => 'sprang', 'participle' => 'sprung', 'es' => 'saltar de golpe', 'family' => 2, 'learn' => false, 'past_alt' => ['sprung'],
            'example' => 'The cat *sprang* off the sofa.', 'example_es' => 'El gato saltó del sofá de golpe.'],

        // 3 · final d → t
        ['base' => 'send', 'past' => 'sent', 'participle' => 'sent', 'es' => 'enviar, mandar', 'family' => 3,
            'example' => 'I *sent* you an email this morning.', 'example_es' => 'Te mandé un correo esta mañana.'],
        ['base' => 'spend', 'past' => 'spent', 'participle' => 'spent', 'es' => 'gastar; pasar (tiempo)', 'family' => 3,
            'example' => 'We *spent* the weekend at my sister\'s house.', 'example_es' => 'Pasamos el fin de semana en casa de mi hermana.'],
        ['base' => 'lend', 'past' => 'lent', 'participle' => 'lent', 'es' => 'prestar', 'family' => 3,
            'example' => 'My neighbor *lent* me his ladder.', 'example_es' => 'Mi vecino me prestó su escalera.'],
        ['base' => 'bend', 'past' => 'bent', 'participle' => 'bent', 'es' => 'doblar, agacharse', 'family' => 3,
            'example' => 'He *bent* down to tie his shoes.', 'example_es' => 'Se agachó para atarse los zapatos.'],
        ['base' => 'build', 'past' => 'built', 'participle' => 'built', 'es' => 'construir', 'family' => 3,
            'example' => 'My father *built* this house in 1990.', 'example_es' => 'Mi padre construyó esta casa en 1990.'],

        // 4 · long ee shortens (+t)
        ['base' => 'sleep', 'past' => 'slept', 'participle' => 'slept', 'es' => 'dormir', 'family' => 4,
            'example' => 'I *slept* eight hours last night.', 'example_es' => 'Anoche dormí ocho horas.'],
        ['base' => 'keep', 'past' => 'kept', 'participle' => 'kept', 'es' => 'guardar, mantener', 'family' => 4,
            'example' => 'She *kept* all the receipts in a box.', 'example_es' => 'Guardó todos los recibos en una caja.'],
        ['base' => 'sweep', 'past' => 'swept', 'participle' => 'swept', 'es' => 'barrer', 'family' => 4,
            'example' => 'I *swept* the floor after the party.', 'example_es' => 'Barrí el piso después de la fiesta.'],
        ['base' => 'weep', 'past' => 'wept', 'participle' => 'wept', 'es' => 'llorar', 'family' => 4,
            'example' => 'She *wept* at the end of the movie.', 'example_es' => 'Lloró al final de la película.'],
        ['base' => 'feel', 'past' => 'felt', 'participle' => 'felt', 'es' => 'sentir', 'family' => 4,
            'example' => 'I *felt* nervous before the interview.', 'example_es' => 'Me sentí nervioso antes de la entrevista.'],
        ['base' => 'meet', 'past' => 'met', 'participle' => 'met', 'es' => 'conocer, encontrarse con', 'family' => 4,
            'example' => 'I *met* my wife at a friend\'s wedding.', 'example_es' => 'Conocí a mi esposa en la boda de un amigo.',
            'trap' => 'No lleva t extra: ya acaba en t, así que solo se acorta (met, no «mett» ni «meeted»).'],
        ['base' => 'creep', 'past' => 'crept', 'participle' => 'crept', 'es' => 'moverse sin hacer ruido', 'family' => 4, 'learn' => false,
            'example' => 'He *crept* into the room so he wouldn\'t wake the baby.', 'example_es' => 'Entró sin hacer ruido para no despertar al bebé.'],
        ['base' => 'feed', 'past' => 'fed', 'participle' => 'fed', 'es' => 'dar de comer', 'family' => 4, 'learn' => false,
            'example' => 'I already *fed* the dog.', 'example_es' => 'Ya le di de comer al perro.'],

        // 5 · sounds "ot" (-ought / -aught)
        ['base' => 'buy', 'past' => 'bought', 'participle' => 'bought', 'es' => 'comprar', 'family' => 5,
            'example' => 'I *bought* new shoes for work.', 'example_es' => 'Compré zapatos nuevos para el trabajo.'],
        ['base' => 'think', 'past' => 'thought', 'participle' => 'thought', 'es' => 'pensar, creer', 'family' => 5,
            'example' => 'I *thought* the store was open on Sunday.', 'example_es' => 'Pensé que la tienda abría el domingo.'],
        ['base' => 'fight', 'past' => 'fought', 'participle' => 'fought', 'es' => 'pelear', 'family' => 5,
            'example' => 'The two brothers *fought* about the car.', 'example_es' => 'Los dos hermanos pelearon por el carro.'],
        ['base' => 'teach', 'past' => 'taught', 'participle' => 'taught', 'es' => 'enseñar', 'family' => 5,
            'example' => 'My mom *taught* me how to cook rice.', 'example_es' => 'Mi mamá me enseñó a cocinar arroz.'],
        ['base' => 'catch', 'past' => 'caught', 'participle' => 'caught', 'es' => 'atrapar, agarrar', 'family' => 5,
            'example' => 'I *caught* the last bus home.', 'example_es' => 'Alcancé el último autobús a casa.'],
        ['base' => 'bring', 'past' => 'brought', 'participle' => 'brought', 'es' => 'traer', 'family' => 5,
            'example' => 'She *brought* a cake to the office.', 'example_es' => 'Ella trajo un pastel a la oficina.',
            'trap' => 'No es «brang»: aunque parezca de la familia de sing, bring va con los que suenan «ot»: brought.'],
        ['base' => 'seek', 'past' => 'sought', 'participle' => 'sought', 'es' => 'buscar (formal)', 'family' => 5,
            'example' => 'They *sought* help from a lawyer.', 'example_es' => 'Buscaron ayuda de un abogado.'],

        // 6 · ow → ew → own
        ['base' => 'know', 'past' => 'knew', 'participle' => 'known', 'es' => 'saber, conocer', 'family' => 6,
            'example' => 'I *knew* the answer, but I was too shy to say it.', 'example_es' => 'Sabía la respuesta, pero me dio pena decirla.'],
        ['base' => 'grow', 'past' => 'grew', 'participle' => 'grown', 'es' => 'crecer, cultivar', 'family' => 6,
            'example' => 'My grandfather *grew* tomatoes in the backyard.', 'example_es' => 'Mi abuelo cultivaba tomates en el patio.'],
        ['base' => 'throw', 'past' => 'threw', 'participle' => 'thrown', 'es' => 'tirar, lanzar', 'family' => 6,
            'example' => 'He *threw* the old papers in the trash.', 'example_es' => 'Tiró los papeles viejos a la basura.'],
        ['base' => 'blow', 'past' => 'blew', 'participle' => 'blown', 'es' => 'soplar', 'family' => 6,
            'example' => 'The wind *blew* all night.', 'example_es' => 'El viento sopló toda la noche.'],
        ['base' => 'fly', 'past' => 'flew', 'participle' => 'flown', 'es' => 'volar', 'family' => 6,
            'example' => 'We *flew* to Miami last summer.', 'example_es' => 'Volamos a Miami el verano pasado.'],
        ['base' => 'draw', 'past' => 'drew', 'participle' => 'drawn', 'es' => 'dibujar', 'family' => 6, 'learn' => false,
            'example' => 'My son *drew* a picture of our dog.', 'example_es' => 'Mi hijo hizo un dibujo de nuestro perro.'],

        // 7 · past with o, participle + en
        ['base' => 'speak', 'past' => 'spoke', 'participle' => 'spoken', 'es' => 'hablar', 'family' => 7,
            'example' => 'I *spoke* with the doctor this morning.', 'example_es' => 'Hablé con el doctor esta mañana.'],
        ['base' => 'break', 'past' => 'broke', 'participle' => 'broken', 'es' => 'romper', 'family' => 7,
            'example' => 'I *broke* my phone screen again.', 'example_es' => 'Otra vez rompí la pantalla del teléfono.'],
        ['base' => 'choose', 'past' => 'chose', 'participle' => 'chosen', 'es' => 'elegir', 'family' => 7,
            'example' => 'We *chose* the blue paint for the kitchen.', 'example_es' => 'Elegimos la pintura azul para la cocina.'],
        ['base' => 'freeze', 'past' => 'froze', 'participle' => 'frozen', 'es' => 'congelar(se)', 'family' => 7,
            'example' => 'The water in the pipes *froze* last winter.', 'example_es' => 'El agua de las tuberías se congeló el invierno pasado.'],
        ['base' => 'wake', 'past' => 'woke', 'participle' => 'woken', 'es' => 'despertar(se)', 'family' => 7,
            'example' => 'I *woke* up at five today.', 'example_es' => 'Hoy me desperté a las cinco.'],
        ['base' => 'steal', 'past' => 'stole', 'participle' => 'stolen', 'es' => 'robar', 'family' => 7,
            'example' => 'Someone *stole* my bike from the garage.', 'example_es' => 'Alguien se robó mi bicicleta del garaje.'],
        ['base' => 'drive', 'past' => 'drove', 'participle' => 'driven', 'es' => 'manejar, conducir', 'family' => 7, 'learn' => false,
            'example' => 'She *drove* to work in the snow.', 'example_es' => 'Manejó al trabajo con nieve.'],
        ['base' => 'write', 'past' => 'wrote', 'participle' => 'written', 'es' => 'escribir', 'family' => 7, 'learn' => false,
            'example' => 'I *wrote* a letter to my cousin in Cuba.', 'example_es' => 'Le escribí una carta a mi primo en Cuba.'],
        ['base' => 'forget', 'past' => 'forgot', 'participle' => 'forgotten', 'es' => 'olvidar', 'family' => 7, 'learn' => false,
            'example' => 'I *forgot* my lunch at home.', 'example_es' => 'Se me olvidó el almuerzo en casa.'],

        // 8 · ear → ore → orn
        ['base' => 'wear', 'past' => 'wore', 'participle' => 'worn', 'es' => 'llevar puesto, usar (ropa)', 'family' => 8,
            'example' => 'He *wore* a suit to the interview.', 'example_es' => 'Se puso traje para la entrevista.'],
        ['base' => 'tear', 'past' => 'tore', 'participle' => 'torn', 'es' => 'rasgar, romper (tela, papel)', 'family' => 8,
            'example' => 'I *tore* my jeans on a fence.', 'example_es' => 'Me rompí los jeans con una cerca.'],
        ['base' => 'swear', 'past' => 'swore', 'participle' => 'sworn', 'es' => 'jurar; decir groserías', 'family' => 8,
            'example' => 'He *swore* he locked the door.', 'example_es' => 'Juró que había cerrado la puerta con llave.'],
        ['base' => 'bear', 'past' => 'bore', 'participle' => 'borne', 'participle_alt' => ['born'], 'es' => 'soportar; dar a luz', 'family' => 8,
            'example' => 'I was *born* in Havana in 1985.', 'example_es' => 'Nací en La Habana en 1985.',
            'trap' => 'Dato curioso: «I was born» (nací) es el participio de bear. Para «soportar» se escribe borne: «costs borne by the company».'],
    ],
];
