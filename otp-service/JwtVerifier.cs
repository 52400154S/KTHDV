using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace PawPay.Otp;

/// <summary>Kết quả xác thực token. Error khác null nghĩa là token không dùng được.</summary>
public sealed record AuthResult(string? Error, string? UserId, string? Role)
{
    public bool IsAdmin => string.Equals(Role, "admin", StringComparison.OrdinalIgnoreCase);
}

/// <summary>
/// Kiểm tra JWT HS256 bằng khóa dùng chung của nhóm (JWT_SECRET).
/// Payload phải có user_id và role, giống các service khác.
/// </summary>
public sealed class JwtVerifier
{
    private readonly byte[] _secret;

    public JwtVerifier(string secret) => _secret = Encoding.UTF8.GetBytes(secret);

    public AuthResult Authenticate(string? authorizationHeader)
    {
        const string prefix = "Bearer ";
        if (string.IsNullOrEmpty(authorizationHeader) ||
            !authorizationHeader.StartsWith(prefix, StringComparison.OrdinalIgnoreCase))
        {
            return Fail("Bạn chưa đăng nhập");
        }

        var parts = authorizationHeader[prefix.Length..].Trim().Split('.');
        if (parts.Length != 3) return Fail("Token không hợp lệ");

        try
        {
            // 1) Chỉ chấp nhận HS256 (chặn alg "none")
            using (var header = JsonDocument.Parse(Base64UrlDecode(parts[0])))
            {
                if (!header.RootElement.TryGetProperty("alg", out var alg) || alg.GetString() != "HS256")
                    return Fail("Token không hợp lệ");
            }

            // 2) Kiểm tra chữ ký
            using var hmac = new HMACSHA256(_secret);
            var expected = hmac.ComputeHash(Encoding.UTF8.GetBytes(parts[0] + "." + parts[1]));
            var actual = Base64UrlDecode(parts[2]);
            if (!CryptographicOperations.FixedTimeEquals(expected, actual))
                return Fail("Token không hợp lệ");

            // 3) Kiểm tra payload
            using var payload = JsonDocument.Parse(Base64UrlDecode(parts[1]));
            var root = payload.RootElement;

            if (root.TryGetProperty("exp", out var exp) && exp.ValueKind == JsonValueKind.Number)
            {
                var expSeconds = exp.TryGetInt64(out var l) ? l : (long)exp.GetDouble();
                if (expSeconds < DateTimeOffset.UtcNow.ToUnixTimeSeconds())
                    return Fail("Token đã hết hạn");
            }

            if (!root.TryGetProperty("user_id", out var uid) || !root.TryGetProperty("role", out var role))
                return Fail("Token không hợp lệ");

            var userId = uid.ValueKind == JsonValueKind.String ? uid.GetString() : uid.GetRawText();
            return new AuthResult(null, userId, role.GetString());
        }
        catch
        {
            return Fail("Token không hợp lệ");
        }
    }

    private static AuthResult Fail(string message) => new(message, null, null);

    private static byte[] Base64UrlDecode(string input)
    {
        var s = input.Replace('-', '+').Replace('_', '/');
        s = s.PadRight(s.Length + (4 - s.Length % 4) % 4, '=');
        return Convert.FromBase64String(s);
    }
}