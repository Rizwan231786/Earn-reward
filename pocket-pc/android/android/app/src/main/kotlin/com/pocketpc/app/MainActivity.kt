package com.pocketpc.app

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, DeviceCapabilities.CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "getCapabilities" -> try {
                        result.success(DeviceCapabilities.collect(this))
                    } catch (e: Exception) {
                        result.error("capabilities_failed", e.message, null)
                    }
                    else -> result.notImplemented()
                }
            }
    }
}
