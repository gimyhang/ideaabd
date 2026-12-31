<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>আপনার নিয়োগপত্র প্রস্তুত</title>
</head>
<body style="margin:0;padding:20px;background:#f8fafc;color:#1e293b;font-family:'Segoe UI',Roboto,Arial,sans-serif;line-height:1.7">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:26px 24px">
        <p style="margin:0 0 14px;font-weight:700;color:#1d4ed8">{{ \App\Support\SiteSetting::name() }}</p>
        <h1 style="font-size:20px;margin:0 0 12px">আপনার নিয়োগপত্র প্রস্তুত</h1>
        <p>{{ $user->name }}, আপনার নিয়োগপত্র পড়ার জন্য খোলা হয়েছে। নিজের অ্যাকাউন্টে লগইন করে পুরো পত্রটি পড়ুন, তারপর ডিজিটাল স্বাক্ষর দিন।</p>
        <p style="margin:22px 0"><a href="{{ route('appointment.mine') }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 26px;border-radius:10px;font-weight:700">নিয়োগপত্র দেখুন</a></p>
        <p style="font-size:14px;color:#475569">কোনো ভুল চোখে পড়লে বা কিছু জানতে চাইলে স্বাক্ষর না করে ওই পাতা থেকেই লিখে জানান।</p>
    </div>
</body>
</html>
