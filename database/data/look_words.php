<?php

// «Mira y dilo» (docs/plan-modulos.md, decision 11): course-1 words (learning English) that a learner can name
// from their emoji alone. Key = the English word; accept = close synonyms that also count as right for the same
// picture (the word itself and regular forms always count). The emoji itself lives in words.emoji; it is noted
// here only to make review easy. Curated by hand: if the picture could mean several words, the word is left out.

return [
    // Module 1
    'run' => ['accept' => ['run']],   // 🏃
    'walk' => ['accept' => ['walk']],   // 🚶
    'write' => ['accept' => ['write']],   // ✍️
    'stop' => ['accept' => ['stop']],   // 🛑
    'wheel' => ['accept' => ['wheel', 'tire', 'tyre']],   // 🛞
    'world' => ['accept' => ['world', 'earth', 'globe', 'planet']],   // 🌍
    // Module 2
    'angry' => ['accept' => ['angry', 'mad']],   // 😠
    'afraid' => ['accept' => ['afraid', 'scared', 'frightened']],   // 😨
    'money' => ['accept' => ['money', 'cash']],   // 💰
    'truck' => ['accept' => ['truck', 'lorry']],   // 🚚
    'key' => ['accept' => ['key']],   // 🔑
    'two' => ['accept' => ['two']],   // 2️⃣
    'three' => ['accept' => ['three']],   // 3️⃣
    'four' => ['accept' => ['four']],   // 4️⃣
    'five' => ['accept' => ['five']],   // 5️⃣
    'six' => ['accept' => ['six']],   // 6️⃣
    'seven' => ['accept' => ['seven']],   // 7️⃣
    'eight' => ['accept' => ['eight']],   // 8️⃣
    'nine' => ['accept' => ['nine']],   // 9️⃣
    'ten' => ['accept' => ['ten']],   // 🔟
    // Module 3
    'hundred' => ['accept' => ['hundred']],   // 💯
    'one' => ['accept' => ['one']],   // 1️⃣
    'up' => ['accept' => ['up']],   // ⬆️
    'child' => ['accept' => ['child', 'kid']],   // 🧒
    // Module 4
    'down' => ['accept' => ['down']],   // ⬇️
    'man' => ['accept' => ['man']],   // 👨
    'woman' => ['accept' => ['woman', 'lady']],   // 👩
    'house' => ['accept' => ['house', 'home']],   // 🏠
    'home' => ['accept' => ['home', 'house']],   // 🏠
    'school' => ['accept' => ['school']],   // 🏫
    'book' => ['accept' => ['book']],   // 📖
    'family' => ['accept' => ['family']],   // 👨‍👩‍👧
    'hand' => ['accept' => ['hand']],   // ✋
    'question' => ['accept' => ['question', 'question mark']],   // ❓
    // Module 5
    'car' => ['accept' => ['car', 'automobile']],   // 🚗
    'city' => ['accept' => ['city']],   // 🏙️
    'train' => ['accept' => ['train']],   // 🚆
    'water' => ['accept' => ['water']],   // 💧
    'party' => ['accept' => ['party', 'celebration']],   // 🎉
    'letter' => ['accept' => ['letter', 'envelope', 'mail']],   // ✉️
    'light' => ['accept' => ['light', 'light bulb', 'bulb']],   // 💡
    'present' => ['accept' => ['present', 'gift']],   // 🎁
    // Module 6
    'eye' => ['accept' => ['eye']],   // 👁️
    'music' => ['accept' => ['music', 'song']],   // 🎵
    'game' => ['accept' => ['game', 'video game']],   // 🎮
    'black' => ['accept' => ['black']],   // ⚫
    'computer' => ['accept' => ['computer', 'laptop']],   // 💻
    'bear' => ['accept' => ['bear']],   // 🐻
    'girl' => ['accept' => ['girl']],   // 👧
    'door' => ['accept' => ['door']],   // 🚪
    'phone' => ['accept' => ['phone', 'cell phone', 'cellphone', 'mobile', 'smartphone']],   // 📱
    'film' => ['accept' => ['film', 'movie']],   // 🎬
    'teacher' => ['accept' => ['teacher']],   // 🧑‍🏫
    // Module 7
    'picture' => ['accept' => ['picture', 'painting', 'image']],   // 🖼️
    'boy' => ['accept' => ['boy']],   // 👦
    'happy' => ['accept' => ['happy', 'glad']],   // 😊
    'kid' => ['accept' => ['kid', 'child']],   // 🧒
    'road' => ['accept' => ['road', 'highway', 'street']],   // 🛣️
    'foot' => ['accept' => ['foot']],   // 🦶
    'news' => ['accept' => ['news', 'newspaper']],   // 📰
    // Module 8
    'fire' => ['accept' => ['fire', 'flame']],   // 🔥
    'police' => ['accept' => ['police', 'police officer', 'policeman', 'cop']],   // 👮
    'laugh' => ['accept' => ['laugh']],   // 😂
    'heart' => ['accept' => ['heart']],   // ❤️
    'bank' => ['accept' => ['bank']],   // 🏦
    'bed' => ['accept' => ['bed']],   // 🛏️
    'station' => ['accept' => ['station', 'train station']],   // 🚉
    'plant' => ['accept' => ['plant', 'seedling', 'sprout']],   // 🌱
    'drink' => ['accept' => ['drink', 'soda']],   // 🥤
    'store' => ['accept' => ['store', 'shop']],   // 🏪
    'pause' => ['accept' => ['pause']],   // ⏸️
    'image' => ['accept' => ['image', 'picture', 'painting']],   // 🖼️
    // Module 9
    'wall' => ['accept' => ['wall', 'brick']],   // 🧱
    'window' => ['accept' => ['window']],   // 🪟
    'tree' => ['accept' => ['tree']],   // 🌳
    'church' => ['accept' => ['church']],   // ⛪
    'hotel' => ['accept' => ['hotel']],   // 🏨
    'movie' => ['accept' => ['movie', 'film']],   // 🎬
    'doctor' => ['accept' => ['doctor']],   // 🧑‍⚕️
    'hospital' => ['accept' => ['hospital']],   // 🏥
    'card' => ['accept' => ['card', 'credit card']],   // 💳
    'television' => ['accept' => ['television', 'tv']],   // 📺
    'red' => ['accept' => ['red']],   // 🔴
    'bus' => ['accept' => ['bus']],   // 🚌
    // Module 10
    'sleep' => ['accept' => ['sleep', 'asleep', 'sleepy']],   // 😴
    'fish' => ['accept' => ['fish']],   // 🐟
    'star' => ['accept' => ['star']],   // ⭐
    'blue' => ['accept' => ['blue']],   // 🔵
    'box' => ['accept' => ['box', 'package', 'parcel']],   // 📦
    'cold' => ['accept' => ['cold', 'freezing']],   // 🥶
    'baby' => ['accept' => ['baby']],   // 👶
    'fly' => ['accept' => ['fly']],   // 🪰
    'dog' => ['accept' => ['dog', 'puppy']],   // 🐕
    'dress' => ['accept' => ['dress']],   // 👗
    'seat' => ['accept' => ['seat']],   // 💺
    'file' => ['accept' => ['file', 'folder']],   // 📁
    // Module 11
    'clock' => ['accept' => ['clock']],   // 🕒
    'green' => ['accept' => ['green']],   // 🟢
    'song' => ['accept' => ['song', 'music']],   // 🎵
    'ring' => ['accept' => ['ring']],   // 💍
    'dance' => ['accept' => ['dance', 'dancer']],   // 💃
    'dollar' => ['accept' => ['dollar', 'bill']],   // 💵
    'sea' => ['accept' => ['sea', 'ocean']],   // 🌊
    'newspaper' => ['accept' => ['newspaper', 'news']],   // 📰
    'blood' => ['accept' => ['blood']],   // 🩸
    'rock' => ['accept' => ['rock', 'stone']],   // 🪨
    // Module 12
    'telephone' => ['accept' => ['telephone', 'phone']],   // ☎️
    'radio' => ['accept' => ['radio']],   // 📻
    'chair' => ['accept' => ['chair']],   // 🪑
    'video' => ['accept' => ['video', 'video camera']],   // 📹
    'ship' => ['accept' => ['ship', 'boat']],   // 🚢
    'leg' => ['accept' => ['leg']],   // 🦵
    'peace' => ['accept' => ['peace']],   // ☮️
    'percentage' => ['accept' => ['percentage', 'percent']],   // %
    // Module 13
    'horse' => ['accept' => ['horse']],   // 🐴
    'taxi' => ['accept' => ['taxi', 'cab']],   // 🚕
    'email' => ['accept' => ['email', 'e-mail']],   // 📧
    'gas' => ['accept' => ['gas', 'gasoline', 'petrol', 'fuel']],   // ⛽
    'ball' => ['accept' => ['ball', 'football']],   // ⚽
    'football' => ['accept' => ['football', 'soccer', 'soccer ball']],   // ⚽
    'map' => ['accept' => ['map']],   // 🗺️
    'island' => ['accept' => ['island']],   // 🏝️
    'rain' => ['accept' => ['rain']],   // 🌧️
    'brain' => ['accept' => ['brain']],   // 🧠
    'lift' => ['accept' => ['lift', 'elevator']],   // 🛗
    'photograph' => ['accept' => ['photograph', 'camera', 'photo']],   // 📷
    'wave' => ['accept' => ['wave']],   // 🌊
    // Module 14
    'mountain' => ['accept' => ['mountain']],   // ⛰️
    'ticket' => ['accept' => ['ticket']],   // 🎫
    'bag' => ['accept' => ['bag', 'handbag', 'purse']],   // 👜
    'plus' => ['accept' => ['plus']],   // ➕
    'plane' => ['accept' => ['plane', 'airplane', 'aeroplane', 'jet']],   // ✈️
    'bird' => ['accept' => ['bird']],   // 🐦
    'flower' => ['accept' => ['flower', 'blossom']],   // 🌸
    'boat' => ['accept' => ['boat', 'sailboat']],   // ⛵
    'fan' => ['accept' => ['fan']],   // 🪭
    'beach' => ['accept' => ['beach']],   // 🏖️
    'nurse' => ['accept' => ['nurse']],   // 👩‍⚕️
    'earth' => ['accept' => ['earth', 'world', 'globe', 'planet']],   // 🌍
    'tire' => ['accept' => ['tire', 'tyre', 'wheel']],   // 🛞
    'package' => ['accept' => ['package', 'box', 'parcel']],   // 📦
    // Module 15
    'cash' => ['accept' => ['cash', 'money']],   // 💵
    'sun' => ['accept' => ['sun']],   // ☀️
    'egg' => ['accept' => ['egg']],   // 🥚
    'wine' => ['accept' => ['wine']],   // 🍷
    'camera' => ['accept' => ['camera']],   // 📷
    'swim' => ['accept' => ['swim']],   // 🏊
    'bomb' => ['accept' => ['bomb']],   // 💣
    'gift' => ['accept' => ['gift', 'present']],   // 🎁
    'stone' => ['accept' => ['stone', 'rock']],   // 🪨
    'climb' => ['accept' => ['climb']],   // 🧗
    'coffee' => ['accept' => ['coffee']],   // ☕
    // Module 16
    'mouth' => ['accept' => ['mouth', 'lips']],   // 👄
    'temperature' => ['accept' => ['temperature', 'thermometer']],   // 🌡️
    'wood' => ['accept' => ['wood', 'log']],   // 🪵
    'shoe' => ['accept' => ['shoe', 'sneaker']],   // 👟
    'finger' => ['accept' => ['finger']],   // ☝️
    'hole' => ['accept' => ['hole']],   // 🕳️
    'tie' => ['accept' => ['tie', 'necktie']],   // 👔
    'chain' => ['accept' => ['chain']],   // ⛓️
    'factory' => ['accept' => ['factory']],   // 🏭
    'label' => ['accept' => ['label', 'tag', 'price tag']],   // 🏷️
    // Module 17
    'bridge' => ['accept' => ['bridge']],   // 🌉
    'ice' => ['accept' => ['ice', 'ice cube']],   // 🧊
    'tea' => ['accept' => ['tea']],   // 🍵
    'lock' => ['accept' => ['lock', 'padlock']],   // 🔒
    'bottle' => ['accept' => ['bottle']],   // 🍾
    'farmer' => ['accept' => ['farmer']],   // 🧑‍🌾
    // Module 18
    'cat' => ['accept' => ['cat', 'kitty', 'kitten']],   // 🐱
    'ear' => ['accept' => ['ear']],   // 👂
    'kiss' => ['accept' => ['kiss']],   // 💋
    'circle' => ['accept' => ['circle']],   // ⭕
    'sick' => ['accept' => ['sick', 'ill']],   // 🤒
    'ill' => ['accept' => ['ill', 'sick']],   // 🤒
    'mail' => ['accept' => ['mail', 'letter', 'envelope']],   // ✉️
    // Module 19
    'hat' => ['accept' => ['hat', 'top hat']],   // 🎩
    'milk' => ['accept' => ['milk']],   // 🥛
    'medicine' => ['accept' => ['medicine', 'pill', 'pills']],   // 💊
    'bone' => ['accept' => ['bone']],   // 🦴
    'yellow' => ['accept' => ['yellow']],   // 🟡
    'hi' => ['accept' => ['hi', 'hello']],   // 👋
    'disk' => ['accept' => ['disk', 'disc', 'cd']],   // 💿
    // Module 20
    'coat' => ['accept' => ['coat', 'jacket']],   // 🧥
    'meat' => ['accept' => ['meat', 'steak']],   // 🥩
    'king' => ['accept' => ['king', 'crown']],   // 👑
    'shirt' => ['accept' => ['shirt', 't-shirt']],   // 👕
    'tennis' => ['accept' => ['tennis']],   // 🎾
    'mouse' => ['accept' => ['mouse']],   // 🐭
    'brown' => ['accept' => ['brown']],   // 🟫
    'slide' => ['accept' => ['slide']],   // 🛝
    'chip' => ['accept' => ['chip', 'fries', 'french fries']],   // 🍟
    // Module 21
    'snow' => ['accept' => ['snow', 'snowflake']],   // ❄️
    'bike' => ['accept' => ['bike', 'bicycle']],   // 🚲
    'storm' => ['accept' => ['storm', 'thunderstorm']],   // ⛈️
    'wing' => ['accept' => ['wing']],   // 🪽
    'tooth' => ['accept' => ['tooth', 'teeth']],   // 🦷
    // Module 22
    'cloud' => ['accept' => ['cloud']],   // ☁️
    'nose' => ['accept' => ['nose']],   // 👃
    'hero' => ['accept' => ['hero', 'superhero']],   // 🦸
    // Module 23
    'cake' => ['accept' => ['cake']],   // 🎂
    'mirror' => ['accept' => ['mirror']],   // 🪞
    'van' => ['accept' => ['van']],   // 🚐
    'planet' => ['accept' => ['planet']],   // 🪐
    'vegetable' => ['accept' => ['vegetable', 'broccoli']],   // 🥦
    'trap' => ['accept' => ['trap', 'mousetrap']],   // 🪤
    // Module 24
    'bread' => ['accept' => ['bread']],   // 🍞
    'jacket' => ['accept' => ['jacket', 'coat']],   // 🧥
    'boot' => ['accept' => ['boot']],   // 🥾
    'desert' => ['accept' => ['desert']],   // 🏜️
    'bowl' => ['accept' => ['bowl']],   // 🥣
    'bath' => ['accept' => ['bath', 'bathtub', 'tub']],   // 🛁
    'pen' => ['accept' => ['pen']],   // 🖊️
    'seal' => ['accept' => ['seal']],   // 🦭
    'tower' => ['accept' => ['tower']],   // 🗼
    'chicken' => ['accept' => ['chicken', 'hen', 'rooster']],   // 🐔
    'virus' => ['accept' => ['virus', 'germ', 'bacteria']],   // 🦠
    'shower' => ['accept' => ['shower']],   // 🚿
    'alarm' => ['accept' => ['alarm', 'alarm clock']],   // ⏰
    // Module 25
    'cigarette' => ['accept' => ['cigarette']],   // 🚬
    'cap' => ['accept' => ['cap', 'baseball cap']],   // 🧢
    'cream' => ['accept' => ['cream', 'ice cream']],   // 🍦
    // Module 26
    'salt' => ['accept' => ['salt']],   // 🧂
    'brush' => ['accept' => ['brush', 'paintbrush']],   // 🖌️
    'golf' => ['accept' => ['golf']],   // ⛳
    'orange' => ['accept' => ['orange']],   // 🍊
    'pig' => ['accept' => ['pig']],   // 🐷
    'cow' => ['accept' => ['cow']],   // 🐄
    'bin' => ['accept' => ['bin', 'trash can', 'garbage can', 'wastebasket']],   // 🗑️
    // Module 27
    'shell' => ['accept' => ['shell', 'seashell']],   // 🐚
    'cheese' => ['accept' => ['cheese']],   // 🧀
    'guitar' => ['accept' => ['guitar']],   // 🎸
    'flag' => ['accept' => ['flag']],   // 🚩
    'piano' => ['accept' => ['piano']],   // 🎹
    'ski' => ['accept' => ['ski']],   // ⛷️
    'moon' => ['accept' => ['moon']],   // 🌙
    'coin' => ['accept' => ['coin']],   // 🪙
    'chocolate' => ['accept' => ['chocolate']],   // 🍫
    'potato' => ['accept' => ['potato']],   // 🥔
    'envelope' => ['accept' => ['envelope', 'letter', 'mail']],   // ✉️
    'knife' => ['accept' => ['knife']],   // 🔪
    'grandmother' => ['accept' => ['grandmother', 'grandma', 'granny']],   // 👵
    // Module 28
    'printer' => ['accept' => ['printer']],   // 🖨️
    'ocean' => ['accept' => ['ocean', 'sea']],   // 🌊
    'castle' => ['accept' => ['castle']],   // 🏰
    'hook' => ['accept' => ['hook']],   // 🪝
    'bell' => ['accept' => ['bell']],   // 🔔
    'rice' => ['accept' => ['rice']],   // 🍚
    'sheep' => ['accept' => ['sheep', 'lamb']],   // 🐑
    'rat' => ['accept' => ['rat']],   // 🐀
    'tent' => ['accept' => ['tent']],   // ⛺
    // Module 29
    'tongue' => ['accept' => ['tongue']],   // 👅
    'rose' => ['accept' => ['rose']],   // 🌹
    'hello' => ['accept' => ['hello', 'hi']],   // 👋
];
