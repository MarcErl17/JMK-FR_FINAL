<?php
/** The menu. Checkout takes names and prices from HERE, never from the browser. */
const MENU_CATEGORIES = [
    'meals'    => ['Meals', ''],
    'drinks'   => ['Drinks', 'Cool, refreshing sips to go with your meal.'],
    'desserts' => ['Desserts', 'Sweet endings, made fresh.'],
];
const PRODUCTS = [
    'c1' => ['name' => 'C1', 'price' => 169.00, 'image' => 'food1.jpg', 'category' => 'meals'],
    'c2' => ['name' => 'C2', 'price' => 99.00,  'image' => 'food2.jpg', 'category' => 'meals'],
    'c3' => ['name' => 'C3', 'price' => 199.00, 'image' => 'food3.jpg', 'category' => 'meals'],
    'd1' => ['name' => 'Calamansi Juice', 'price' => 49.00, 'image' => 'assets/img/calamnsi_juice.jpg', 'category' => 'drinks'],
    'd2' => ['name' => 'Mango Shake', 'price' => 79.00, 'image' => 'assets/img/mango_shake.jpg', 'category' => 'drinks'],
    'd3' => ['name' => 'Buko Juice',  'price' => 59.00, 'image' => 'assets/img/bukojuice.jpg',   'category' => 'drinks'],
    's1' => ['name' => 'Leche Flan',  'price' => 69.00, 'image' => 'assets/img/letche_flan.jpg', 'category' => 'desserts'],
    's2' => ['name' => 'Halo-Halo',   'price' => 99.00, 'image' => 'assets/img/halohalo.jpg',    'category' => 'desserts'],
    's3' => ['name' => 'Turon',       'price' => 49.00, 'image' => 'assets/img/turon.jpg',       'category' => 'desserts'],
];
