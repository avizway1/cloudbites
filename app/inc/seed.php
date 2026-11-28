<?php
// Default menu: used on first run and by "Reset demo data" in the kitchen.
// Prices are in CURRENCY (config.php). Emoji are used as dish pictures
// until you upload a real photo from the kitchen dashboard.
return [
    ['id' => 'masala-dosa', 'name' => 'Masala Dosa', 'category' => 'South Indian', 'price' => 120, 'emoji' => '🫓', 'veg' => true, 'bestseller' => true,
     'desc' => 'Crispy golden crepe with spiced potato filling, coconut chutney and sambar.'],
    ['id' => 'idli-sambar', 'name' => 'Idli Sambar (4 pcs)', 'category' => 'South Indian', 'price' => 90, 'emoji' => '🍙', 'veg' => true,
     'desc' => 'Soft steamed rice cakes with piping hot sambar and two chutneys.'],
    ['id' => 'paneer-butter-masala', 'name' => 'Paneer Butter Masala', 'category' => 'North Indian', 'price' => 240, 'emoji' => '🍛', 'veg' => true, 'bestseller' => true,
     'desc' => 'Cottage cheese in a rich, buttery tomato gravy. Comes with 2 butter naan.'],
    ['id' => 'chole-bhature', 'name' => 'Chole Bhature', 'category' => 'North Indian', 'price' => 160, 'emoji' => '🥘', 'veg' => true,
     'desc' => 'Spicy chickpea curry with two fluffy bhature and pickled onions.'],
    ['id' => 'veg-biryani', 'name' => 'Hyderabadi Veg Biryani', 'category' => 'Biryani', 'price' => 210, 'emoji' => '🍚', 'veg' => true,
     'desc' => 'Fragrant basmati layered with vegetables and saffron, slow-cooked on dum. With raita.'],
    ['id' => 'chicken-biryani', 'name' => 'Chicken Dum Biryani', 'category' => 'Biryani', 'price' => 280, 'emoji' => '🍗', 'veg' => false, 'bestseller' => true,
     'desc' => 'Tender chicken and long-grain rice sealed and cooked on dum. With salan and raita.'],
    ['id' => 'pav-bhaji', 'name' => 'Pav Bhaji', 'category' => 'Fast Food', 'price' => 140, 'emoji' => '🥖', 'veg' => true,
     'desc' => 'Buttery mashed-vegetable bhaji with two toasted pav, onions and lemon.'],
    ['id' => 'margherita-pizza', 'name' => 'Margherita Pizza', 'category' => 'Fast Food', 'price' => 250, 'emoji' => '🍕', 'veg' => true,
     'desc' => '10" hand-tossed pizza with tomato sauce, mozzarella and fresh basil.'],
    ['id' => 'veg-burger', 'name' => 'Crispy Veg Burger', 'category' => 'Fast Food', 'price' => 130, 'emoji' => '🍔', 'veg' => true,
     'desc' => 'Crunchy veggie patty, lettuce, tomato and house mayo in a toasted bun.'],
    ['id' => 'gulab-jamun', 'name' => 'Gulab Jamun (2 pcs)', 'category' => 'Desserts', 'price' => 70, 'emoji' => '🍡', 'veg' => true,
     'desc' => 'Warm milk dumplings soaked in rose and cardamom syrup.'],
    ['id' => 'mango-lassi', 'name' => 'Mango Lassi', 'category' => 'Beverages', 'price' => 90, 'emoji' => '🥭', 'veg' => true,
     'desc' => 'Thick chilled yoghurt shake blended with Alphonso mango pulp.'],
    ['id' => 'filter-coffee', 'name' => 'Filter Coffee', 'category' => 'Beverages', 'price' => 50, 'emoji' => '☕', 'veg' => true,
     'desc' => 'Strong South Indian decoction coffee with frothy hot milk.'],
];
