// PawPay - OTP & Notification Service (C#, ASP.NET Core minimal API, cổng 3005)
//
// API (xem API_CONTRACT.md):
//   POST /otp/generate           { transaction_id, email }                    Payment gọi (token admin)
//   POST /otp/verify             { transaction_id, code }                     Payment gọi (token admin)
//   POST /notifications/success  { email, transaction_id, bill_id, amount }   Payment gọi (token admin)
//   GET  /admin/otp-logs                                                      Gateway gọi (token admin)
//   GET  /health
//
// Lỗi luôn trả { "message": "..." } kèm đúng HTTP status.

using System.Globalization;
using System.Net.Mail;
using System.Text.Json;
using PawPay.Otp;

Console.OutputEncoding = System.Text.Encoding.UTF8;

const int MaxTtlSeconds = 300; // OTP hiệu lực tối đa 5 phút theo đề

static string? Env(string name) =>
    string.IsNullOrWhiteSpace(Environment.GetEnvironmentVariable(name)) ? null : Environment.GetEnvironmentVariable(name);

var port = Env("OTP_PORT") ?? "3005";
var secret = Env("JWT_SECRET") ?? "pawpay_dev_secret_2026";
var ttlSeconds = int.TryParse(Env("OTP_TTL_SECONDS"), out var t) ? Math.Clamp(t, 30, MaxTtlSeconds) : MaxTtlSeconds;
var dataDir = Env("DATA_DIR") ?? "data";
var host = Env("OTP_HOST") ?? "localhost"; // Docker đặt OTP_HOST=0.0.0.0
Directory.CreateDirectory(dataDir);

var builder = WebApplication.CreateBuilder(args);
builder.WebHost.UseUrls($"http://{host}:{port}");
builder.Services.ConfigureHttpJsonOptions(o =>
    o.SerializerOptions.PropertyNamingPolicy = JsonNamingPolicy.SnakeCaseLower);

var app = builder.Build();

var jwt = new JwtVerifier(secret);
var store = new OtpStore(Path.Combine(dataDir, "otp-store.json"), TimeSpan.FromSeconds(ttlSeconds));
IEmailSender mail = (IEmailSender?)SmtpEmailSender.TryCreate() ?? new ConsoleEmailSender(dataDir);
var ttlMinutes = ttlSeconds / 60;

// ---------------------------------------------------------------- tiện ích
IResult Msg(int status, string message) => Results.Json(new { message }, statusCode: status);

// Trả về lỗi 401/403 nếu không đủ quyền, null nếu hợp lệ. Các API nội bộ yêu cầu token role admin.
IResult? Authorize(HttpRequest req)
{
    var auth = jwt.Authenticate(req.Headers.Authorization.ToString());
    if (auth.Error is not null) return Msg(401, auth.Error);
    if (!auth.IsAdmin) return Msg(403, "Bạn không có quyền thực hiện thao tác này");
    return null;
}

async Task<JsonElement?> ReadJson(HttpRequest req)
{
    try
    {
        using var doc = await JsonDocument.ParseAsync(req.Body);
        return doc.RootElement.Clone();
    }
    catch
    {
        return null;
    }
}

// Đọc một trường dạng chuỗi hoặc số (transaction_id có thể là 12 hoặc "12")
string? GetText(JsonElement? body, string name)
{
    if (body is not { ValueKind: JsonValueKind.Object } obj || !obj.TryGetProperty(name, out var p)) return null;
    return p.ValueKind switch
    {
        JsonValueKind.String => p.GetString(),
        JsonValueKind.Number => p.GetRawText(),
        _ => null
    };
}

bool IsEmail(string? value) => value is not null && MailAddress.TryCreate(value.Trim(), out _);

// ---------------------------------------------------------------- xử lý lỗi chung
app.UseExceptionHandler(errorApp => errorApp.Run(async ctx =>
{
    ctx.Response.StatusCode = StatusCodes.Status500InternalServerError;
    await ctx.Response.WriteAsJsonAsync(new { message = "Lỗi hệ thống" });
}));

// ---------------------------------------------------------------- API
app.MapGet("/health", () => Results.Json(new { status = "ok", service = "otp", mail = mail.Mode }));

// Sinh OTP và gửi qua email
app.MapPost("/otp/generate", async (HttpRequest req) =>
{
    if (Authorize(req) is { } denied) return denied;

    var json = await ReadJson(req);
    var transactionId = GetText(json, "transaction_id")?.Trim();
    var email = GetText(json, "email")?.Trim();

    if (string.IsNullOrEmpty(transactionId)) return Msg(400, "Thiếu transaction_id");
    if (!IsEmail(email)) return Msg(400, "Email không hợp lệ");

    var record = store.Create(transactionId, email!);
    var (subject, text) = MailTemplates.Otp(record.Code, transactionId, ttlMinutes);
    try
    {
        await mail.SendAsync(email!, subject, text);
    }
    catch (Exception ex)
    {
        store.Revoke(record.Id); // email không đi được thì mã này không được dùng
        Console.WriteLine($"Không gửi được email OTP tới {email}: {ex.Message}");
        return Msg(502, "Không gửi được email chứa mã OTP");
    }

    // Không trả mã OTP về cho người gọi
    return Results.Json(new { message = "Đã gửi OTP", expires_at = record.ExpiresAt });
});

// Xác thực OTP: 200 nếu đúng, còn hạn và chưa dùng; ngược lại 400
app.MapPost("/otp/verify", async (HttpRequest req) =>
{
    if (Authorize(req) is { } denied) return denied;

    var json = await ReadJson(req);
    var transactionId = GetText(json, "transaction_id")?.Trim();
    var code = GetText(json, "code")?.Trim();
    if (string.IsNullOrEmpty(transactionId) || string.IsNullOrEmpty(code))
        return Msg(400, "Thiếu transaction_id hoặc code");

    return store.Verify(transactionId, code) switch
    {
        VerifyResult.Ok => Results.Json(new { message = "OTP hợp lệ" }),
        VerifyResult.Expired => Msg(400, "Mã OTP đã hết hạn"),
        VerifyResult.AlreadyUsed => Msg(400, "Mã OTP đã được sử dụng"),
        _ => Msg(400, "Mã OTP không đúng")
    };
});

// Email xác nhận giao dịch thành công
app.MapPost("/notifications/success", async (HttpRequest req) =>
{
    if (Authorize(req) is { } denied) return denied;

    var json = await ReadJson(req);
    var email = GetText(json, "email")?.Trim();
    var transactionId = GetText(json, "transaction_id")?.Trim();
    if (!IsEmail(email)) return Msg(400, "Email không hợp lệ");
    if (string.IsNullOrEmpty(transactionId)) return Msg(400, "Thiếu transaction_id");

    var billId = GetText(json, "bill_id")?.Trim();
    decimal? amount = decimal.TryParse(GetText(json, "amount"), NumberStyles.Number, CultureInfo.InvariantCulture, out var a) ? a : null;

    var (subject, text) = MailTemplates.PaymentSuccess(transactionId, billId, amount);
    try
    {
        await mail.SendAsync(email!, subject, text);
    }
    catch (Exception ex)
    {
        Console.WriteLine($"Không gửi được email xác nhận tới {email}: {ex.Message}");
        return Msg(502, "Không gửi được email xác nhận");
    }
    return Results.Json(new { message = "Đã gửi email xác nhận" });
});

// Log OTP cho trang quản trị (chỉ admin)
app.MapGet("/admin/otp-logs", (HttpRequest req) =>
{
    if (Authorize(req) is { } denied) return denied;

    var logs = store.All().Select(r => new
    {
        id = r.Id,
        transaction_id = r.TransactionId,
        code = r.Code,
        expires_at = r.ExpiresAt,
        used = r.Used
    });
    return Results.Json(logs);
});

app.MapFallback(() => Msg(404, "Không tìm thấy đường dẫn"));

Console.WriteLine($"OTP Service: http://localhost:{port} | gửi email: {mail.Mode} | OTP hiệu lực {ttlSeconds} giây");
app.Run();