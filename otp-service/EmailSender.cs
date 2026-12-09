using System.Globalization;
using System.Net;
using System.Net.Mail;
using System.Text;

namespace PawPay.Otp;

public interface IEmailSender
{
    /// <summary>Tên chế độ gửi, in ra khi khởi động.</summary>
    string Mode { get; }

    Task SendAsync(string to, string subject, string body);
}

/// <summary>
/// Gửi email thật qua SMTP. Cấu hình bằng biến môi trường:
/// SMTP_HOST, SMTP_PORT (mặc định 587), SMTP_USER, SMTP_PASS, SMTP_FROM (mặc định = SMTP_USER), SMTP_SSL (mặc định true).
/// Với Gmail: SMTP_HOST=smtp.gmail.com, SMTP_USER=địa chỉ Gmail, SMTP_PASS=Mật khẩu ứng dụng (App password).
/// </summary>
public sealed class SmtpEmailSender : IEmailSender
{
    private readonly string _host, _user, _pass, _from;
    private readonly int _port;
    private readonly bool _ssl;

    private SmtpEmailSender(string host, int port, string user, string pass, string from, bool ssl)
    {
        _host = host; _port = port; _user = user; _pass = pass; _from = from; _ssl = ssl;
    }

    public string Mode => $"SMTP ({_host}:{_port})";

    public static SmtpEmailSender? TryCreate()
    {
        var host = Environment.GetEnvironmentVariable("SMTP_HOST");
        var user = Environment.GetEnvironmentVariable("SMTP_USER");
        var pass = Environment.GetEnvironmentVariable("SMTP_PASS");
        if (string.IsNullOrWhiteSpace(host) || string.IsNullOrWhiteSpace(user) || string.IsNullOrWhiteSpace(pass))
            return null;

        var port = int.TryParse(Environment.GetEnvironmentVariable("SMTP_PORT"), out var p) ? p : 587;
        var from = Environment.GetEnvironmentVariable("SMTP_FROM");
        var ssl = !string.Equals(Environment.GetEnvironmentVariable("SMTP_SSL"), "false", StringComparison.OrdinalIgnoreCase);
        return new SmtpEmailSender(host, port, user, pass, string.IsNullOrWhiteSpace(from) ? user : from, ssl);
    }

    public async Task SendAsync(string to, string subject, string body)
    {
#pragma warning disable SYSLIB0014 // SmtpClient đủ dùng cho bài này
        using var client = new SmtpClient(_host, _port)
        {
            EnableSsl = _ssl,
            Credentials = new NetworkCredential(_user, _pass),
            Timeout = 15000
        };
#pragma warning restore SYSLIB0014

        using var message = new MailMessage(new MailAddress(_from, "PawPay"), new MailAddress(to))
        {
            Subject = subject,
            Body = body,
            SubjectEncoding = Encoding.UTF8,
            BodyEncoding = Encoding.UTF8
        };
        await client.SendMailAsync(message);
    }
}

/// <summary>
/// Chế độ phát triển (chưa cấu hình SMTP): không gửi email thật, in nội dung ra màn hình
/// và ghi vào data/last_mail.txt để lấy mã OTP khi demo.
/// </summary>
public sealed class ConsoleEmailSender : IEmailSender
{
    private readonly string _file;

    public ConsoleEmailSender(string dataDir) => _file = Path.Combine(dataDir, "last_mail.txt");

    public string Mode => "CONSOLE (chưa cấu hình SMTP, không gửi email thật)";

    public Task SendAsync(string to, string subject, string body)
    {
        var text = $"[EMAIL GIẢ LẬP] Tới: {to} | {subject}{Environment.NewLine}{body}{Environment.NewLine}";
        Console.WriteLine("------------------------------------------------------------");
        Console.WriteLine(text.TrimEnd());
        Console.WriteLine("------------------------------------------------------------");
        File.WriteAllText(_file, text, Encoding.UTF8);
        return Task.CompletedTask;
    }
}

/// <summary>Nội dung các email gửi cho người dùng.</summary>
public static class MailTemplates
{
    public static (string Subject, string Body) Otp(string code, string transactionId, int ttlMinutes) => (
        "PawPay - Mã xác thực giao dịch",
        $"Xin chào,{Environment.NewLine}{Environment.NewLine}" +
        $"Mã OTP xác thực giao dịch #{transactionId} của bạn là: {code}{Environment.NewLine}" +
        $"Mã có hiệu lực trong {ttlMinutes} phút và chỉ dùng được một lần.{Environment.NewLine}{Environment.NewLine}" +
        $"Tuyệt đối không chia sẻ mã này cho bất kỳ ai. Nếu bạn không thực hiện giao dịch, hãy bỏ qua email này.{Environment.NewLine}{Environment.NewLine}" +
        "PawPay");

    public static (string Subject, string Body) PaymentSuccess(string transactionId, string? billId, decimal? amount) => (
        "PawPay - Thanh toán thành công",
        $"Xin chào,{Environment.NewLine}{Environment.NewLine}" +
        $"Giao dịch #{transactionId} đã được thanh toán thành công.{Environment.NewLine}" +
        (billId is null ? "" : $"Hóa đơn: #{billId}{Environment.NewLine}") +
        (amount is null ? "" : $"Số tiền: {FormatVnd(amount.Value)}{Environment.NewLine}") +
        $"{Environment.NewLine}Cảm ơn bạn đã sử dụng PawPay.");

    // Định dạng 150000 -> "150.000 đ" (không dùng culture vì chạy ở chế độ invariant)
    private static string FormatVnd(decimal value) =>
        value.ToString("N0", CultureInfo.InvariantCulture).Replace(',', '.') + " đ";
}