@props(['title' => 'ZeraFase'])

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="Atividades, entregas e quizzes ao vivo para a sua turma, com XP, moedas e conquistas.">
    <meta name="theme-color" content="#004C94">
    <link rel="icon" href="{{ asset('images/logo-icon.png') }}" type="image/png">
    <x-accessibility.head />
    @vite(['resources/css/app.css', 'resources/js/accessibility.js'])
</head>
<body class="flex min-h-dvh flex-col overflow-x-hidden bg-azul font-sans text-white antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:bg-white focus:p-3 focus:font-semibold focus:text-noite">Pular para o conteúdo</a>
    {{ $slot }}
</body>
</html>
