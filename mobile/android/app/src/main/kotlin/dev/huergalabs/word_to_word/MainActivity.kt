package dev.huergalabs.word_to_word

import android.Manifest
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import androidx.core.view.WindowCompat
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.util.concurrent.Executors

class MainActivity : FlutterActivity() {
    private val worker = Executors.newSingleThreadExecutor()
    private val main = Handler(Looper.getMainLooper())
    private var pendingPermission: MethodChannel.Result? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // Edge-to-edge on every Android version (Android 15+ already forces it when targeting SDK 35+).
        // Transparent status/navigation bars; Flutter pads the content with SafeArea / MediaQuery.
        // FlutterActivity is not a ComponentActivity, so we use the androidx.core version of enableEdgeToEdge.
        WindowCompat.enableEdgeToEdge(window)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // AirPods: apagar la detección de conversación mientras practicas (ver AirPodsControl).
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "w2w/airpods").setMethodCallHandler { call, result ->
            when (call.method) {
                "permission" -> {
                    if (AirPodsControl.hasPermission(this)) result.success(true)
                    else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                        pendingPermission = result
                        requestPermissions(arrayOf(Manifest.permission.BLUETOOTH_CONNECT), 4711)
                    } else result.success(true)
                }
                // Ajustes de la app (para dar el permiso a mano si se negó antes).
                "settings" -> {
                    startActivity(android.content.Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        android.net.Uri.fromParts("package", packageName, null)))
                    result.success(true)
                }
                // Ajustes de Bluetooth del teléfono, para conectar los auriculares sin salir a buscarlos.
                "bluetooth" -> {
                    try {
                        startActivity(android.content.Intent(android.provider.Settings.ACTION_BLUETOOTH_SETTINGS))
                        result.success(true)
                    } catch (e: Exception) {
                        result.success(false)
                    }
                }
                "connected" -> worker.execute {
                    val d = AirPodsControl.connectedAirPods(this)
                    main.post { result.success(d != null) }
                }
                "quiet" -> {
                    val on = call.argument<Boolean>("on") ?: true
                    worker.execute {
                        val ok = AirPodsControl.setQuiet(this, on)
                        main.post { result.success(ok) }
                    }
                }
                else -> result.notImplemented()
            }
        }
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 4711) {
            pendingPermission?.success(grantResults.isNotEmpty() && grantResults[0] == android.content.pm.PackageManager.PERMISSION_GRANTED)
            pendingPermission = null
        }
    }
}
