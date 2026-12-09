using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace PawPay.Otp;

/// <summary>Một mã OTP đã sinh ra. Tên trường theo API_CONTRACT (otp_codes).</summary>
public sealed class OtpRecord
{
    public long Id { get; set; }
    public string TransactionId { get; set; } = "";
    public string Code { get; set; } = "";
    public string Email { get; set; } = "";
    public DateTimeOffset CreatedAt { get; set; }
    public DateTimeOffset ExpiresAt { get; set; }
    public bool Used { get; set; }

    public bool IsActive(DateTimeOffset now) => !Used && ExpiresAt > now;
}

public enum VerifyResult { Ok, Wrong, Expired, AlreadyUsed }

/// <summary>
/// Kho lưu OTP dạng tài liệu JSON (NoSQL) trong một file, ghi lại sau mỗi thay đổi nên không mất dữ liệu khi tắt service.
/// Mọi thao tác nằm trong một khóa nên an toàn khi nhiều request đến cùng lúc.
/// </summary>
public sealed class OtpStore
{
    private static readonly JsonSerializerOptions JsonOptions = new()
    {
        PropertyNamingPolicy = JsonNamingPolicy.SnakeCaseLower,
        WriteIndented = true
    };

    private readonly object _lock = new();
    private readonly string _file;
    private readonly TimeSpan _ttl;
    private List<OtpRecord> _items = new();

    public OtpStore(string file, TimeSpan ttl)
    {
        _file = file;
        _ttl = ttl;
        if (File.Exists(file))
        {
            try
            {
                _items = JsonSerializer.Deserialize<List<OtpRecord>>(File.ReadAllText(file), JsonOptions) ?? new();
            }
            catch (JsonException)
            {
                Console.WriteLine($"CẢNH BÁO: file {file} bị hỏng, bắt đầu lại với dữ liệu trống.");
            }
        }
    }

    /// <summary>
    /// Sinh OTP 6 số gắn với một giao dịch. Mã mới làm các mã còn hiệu lực trước đó của cùng giao dịch hết hạn,
    /// và không trùng với bất kỳ OTP nào đang còn hiệu lực của giao dịch khác.
    /// </summary>
    public OtpRecord Create(string transactionId, string email)
    {
        lock (_lock)
        {
            var now = DateTimeOffset.UtcNow;

            foreach (var old in _items.Where(r => r.TransactionId == transactionId && r.IsActive(now)))
                old.ExpiresAt = now;

            var activeCodes = _items.Where(r => r.IsActive(now)).Select(r => r.Code).ToHashSet();
            string code;
            do
            {
                code = RandomNumberGenerator.GetInt32(0, 1_000_000).ToString("D6");
            } while (activeCodes.Contains(code));

            var record = new OtpRecord
            {
                Id = _items.Count == 0 ? 1 : _items.Max(r => r.Id) + 1,
                TransactionId = transactionId,
                Code = code,
                Email = email,
                CreatedAt = now,
                ExpiresAt = now + _ttl,
                Used = false
            };
            _items.Add(record);
            Save();
            return record;
        }
    }

    /// <summary>Hủy một OTP (dùng khi gửi email thất bại để mã đó không còn dùng được).</summary>
    public void Revoke(long id)
    {
        lock (_lock)
        {
            var record = _items.FirstOrDefault(r => r.Id == id);
            if (record is null) return;
            record.ExpiresAt = DateTimeOffset.UtcNow;
            Save();
        }
    }

    /// <summary>Xác thực OTP: đúng, còn hạn, chưa dùng thì đánh dấu đã dùng (chỉ thành công một lần).</summary>
    public VerifyResult Verify(string transactionId, string code)
    {
        lock (_lock)
        {
            var now = DateTimeOffset.UtcNow;
            var candidates = _items.Where(r => r.TransactionId == transactionId && SameCode(r.Code, code)).ToList();

            var valid = candidates.FirstOrDefault(r => r.IsActive(now));
            if (valid is not null)
            {
                valid.Used = true;
                Save();
                return VerifyResult.Ok;
            }

            if (candidates.Any(r => r.Used)) return VerifyResult.AlreadyUsed;
            if (candidates.Count > 0) return VerifyResult.Expired;
            return VerifyResult.Wrong;
        }
    }

    /// <summary>Toàn bộ log OTP, mới nhất trước (cho trang quản trị).</summary>
    public List<OtpRecord> All()
    {
        lock (_lock)
        {
            return _items.OrderByDescending(r => r.Id).ToList();
        }
    }

    private static bool SameCode(string stored, string given)
    {
        var a = Encoding.UTF8.GetBytes(stored);
        var b = Encoding.UTF8.GetBytes(given);
        return a.Length == b.Length && CryptographicOperations.FixedTimeEquals(a, b);
    }

    // Ghi ra file tạm rồi đổi tên để file không bao giờ bị ghi dở. Gọi bên trong khóa.
    private void Save()
    {
        var tmp = _file + ".tmp";
        File.WriteAllText(tmp, JsonSerializer.Serialize(_items, JsonOptions));
        File.Move(tmp, _file, overwrite: true);
    }
}