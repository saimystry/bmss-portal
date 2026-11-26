using System;
using System.IO;
using System.Text.Json;

namespace PlannerVaultViewer;

public sealed class AppConfig
{
    public string[] ApiEndpoints { get; set; } =
    {
        "http://localhost/plannervault/viewer/api.php",
        "http://127.0.0.1/plannervault/viewer/api.php"
    };

    public static AppConfig Load()
    {
        string path = Path.Combine(AppContext.BaseDirectory, "plannervaultviewer.config.json");
        return File.Exists(path)
            ? JsonSerializer.Deserialize<AppConfig>(File.ReadAllText(path))
                ?? throw new InvalidDataException("The viewer configuration is empty.")
            : new AppConfig();
    }

    public bool IsApiAllowed(Uri api)
    {
        if ((api.Scheme != Uri.UriSchemeHttps && !(api.IsLoopback && api.Scheme == Uri.UriSchemeHttp))
            || api.UserInfo.Length != 0 || api.Query.Length != 0 || api.Fragment.Length != 0) return false;
        foreach (var endpoint in ApiEndpoints)
        {
            if (Uri.TryCreate(endpoint, UriKind.Absolute, out var allowed)
                && Uri.Compare(api, allowed, UriComponents.HttpRequestUrl, UriFormat.UriEscaped, StringComparison.Ordinal) == 0)
                return true;
        }
        return false;
    }
}
