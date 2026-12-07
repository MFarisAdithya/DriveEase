<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>500 - Gangguan Server | DriveEase</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background-color: #E2F2F8;
            color: #002941;
            font-family: 'Poppins', ui-sans-serif, system-ui, -apple-system, sans-serif;
            text-align: center;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 28rem;
            background-color: #F5FAFC;
            border: 1px solid #D5E4EB;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 41, 65, 0.1), 0 8px 10px -6px rgba(0, 41, 65, 0.08);
        }
        .icon-wrap {
            width: 4rem;
            height: 4rem;
            border-radius: 9999px;
            background-color: #FCECEF;
            color: #A32638;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
        }
        .icon-wrap svg {
            width: 2rem;
            height: 2rem;
        }
        h1 {
            margin: 0 0 0.5rem;
            font-size: 1.875rem;
            line-height: 2.25rem;
            font-weight: 800;
        }
        h2 {
            margin: 0 0 0.5rem;
            font-size: 1rem;
            line-height: 1.5rem;
            font-weight: 700;
        }
        p {
            margin: 0 0 1.5rem;
            font-size: 0.75rem;
            line-height: 1.625;
            color: #526878;
        }
        a.btn {
            display: inline-block;
            padding: 0.625rem 1.25rem;
            background-color: #FD6E6E;
            color: #002941;
            font-size: 0.75rem;
            font-weight: 600;
            text-decoration: none;
            border-radius: 0.5rem;
            transition: background-color 0.15s ease;
        }
        a.btn:hover {
            background-color: #F85F64;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon-wrap">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <h1>500</h1>
        <h2>Terjadi Gangguan pada Server</h2>
        <p>
            Maaf, sistem mengalami kendala tak terduga saat memproses permintaan Anda. Silakan coba beberapa saat lagi atau kembali ke beranda.
        </p>
        <a href="{{ url('/') }}" class="btn">Kembali ke Beranda</a>
    </div>
</body>
</html>
