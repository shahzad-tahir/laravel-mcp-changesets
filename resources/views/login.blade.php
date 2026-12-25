<x-layout title="Log in">
    <h1>Log in</h1>
    <form method="post" action="{{ route('login') }}" class="stack">
        @csrf
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
        <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
        <button>Log in</button>
    </form>
</x-layout>
