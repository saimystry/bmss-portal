using System;
using System.IO;

namespace PlannerVaultViewer;

/// <summary>A stable per-user device id, stored once under %LOCALAPPDATA%.</summary>
public static class DeviceId
{
    public static string Get()
    {
        try
        {
            var dir = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "PlannerVaultViewer");
            Directory.CreateDirectory(dir);
            var file = Path.Combine(dir, "device.id");
            if (File.Exists(file))
            {
                var id = File.ReadAllText(file).Trim();
                if (Guid.TryParse(id, out _)) return id;
            }
            var guid = Guid.NewGuid().ToString();
            File.WriteAllText(file, guid);
            return guid;
        }
        catch
        {
            return Guid.NewGuid().ToString();
        }
    }
}
