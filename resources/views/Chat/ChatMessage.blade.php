<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Chat</title>
    @vite(['resources/js/app.js'])

</head>
<body>
    <div class="dev">
        صفحة الرسالة التجريبية 
    </div>

<script>
    window.chatUserId = '{{ auth()->id() }}';
</script>

@vite(['resources/js/app.js'])
</body>
</html>