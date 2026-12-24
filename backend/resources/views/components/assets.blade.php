{{-- Charge les couleurs et les scripts du site. --}}
@once
@include('components.appearance')
@vite(['resources/css/app.css', 'resources/js/app.js'])
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..24,400,0,0&display=swap">
@endonce
