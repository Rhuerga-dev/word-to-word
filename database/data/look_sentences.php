<?php

// Path stage 3, «Contar qué está pasando» (docs/plan-camino.md): what is happening in each clip (public/look/clips/<key>.webp,
// drawn by tools/look-clips). subject = ways to say who (it/he/she for animals too), verb = accepted verbs, base form => -ing form.

return [
    'the-dog-is-running' => ['text' => 'The dog is running.', 'es' => 'El perro está corriendo.', 'subject' => ['dog', 'puppy', 'it', 'he', 'she'], 'verb' => ['run' => 'running', 'jump' => 'jumping']],
    'he-is-sleeping' => ['text' => 'He is sleeping.', 'es' => 'Él está durmiendo.', 'subject' => ['he', 'man', 'boy', 'guy', 'she'], 'verb' => ['sleep' => 'sleeping', 'dream' => 'dreaming', 'snore' => 'snoring', 'rest' => 'resting']],
    'she-is-drinking-coffee' => ['text' => 'She is drinking coffee.', 'es' => 'Ella está tomando café.', 'subject' => ['she', 'woman', 'girl', 'lady'], 'verb' => ['drink' => 'drinking', 'have' => 'having', 'take' => 'taking']],
    'the-bird-is-flying' => ['text' => 'The bird is flying.', 'es' => 'El pájaro está volando.', 'subject' => ['bird', 'it', 'he', 'she'], 'verb' => ['fly' => 'flying']],
    'he-is-walking' => ['text' => 'He is walking.', 'es' => 'Él está caminando.', 'subject' => ['he', 'man', 'boy', 'guy'], 'verb' => ['walk' => 'walking']],
    'the-cat-is-eating' => ['text' => 'The cat is eating.', 'es' => 'El gato está comiendo.', 'subject' => ['cat', 'kitten', 'it', 'he', 'she'], 'verb' => ['eat' => 'eating']],
    'she-is-opening-the-door' => ['text' => 'She is opening the door.', 'es' => 'Ella está abriendo la puerta.', 'subject' => ['she', 'woman', 'girl', 'lady'], 'verb' => ['open' => 'opening']],
    'he-is-reading-a-book' => ['text' => 'He is reading a book.', 'es' => 'Él está leyendo un libro.', 'subject' => ['he', 'man', 'boy', 'guy'], 'verb' => ['read' => 'reading']],
    'the-car-is-stopping' => ['text' => 'The car is stopping.', 'es' => 'El coche está parando.', 'subject' => ['car', 'it', 'driver', 'he', 'she'], 'verb' => ['stop' => 'stopping', 'brake' => 'braking', 'wait' => 'waiting']],
    'it-is-raining' => ['text' => 'It is raining.', 'es' => 'Está lloviendo.', 'subject' => ['it'], 'verb' => ['rain' => 'raining']],
];
